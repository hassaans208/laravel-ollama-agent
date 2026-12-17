<?php

namespace App\Services\Agent;

use App\Contracts\LlmClient;
use App\Models\LlmCall;
use Illuminate\Support\Str;

/**
 * Runs the OpenAI-compatible tool-calling loop: ask the model, execute any
 * tools it requests, feed the results back, repeat, until the model answers
 * with plain content or the step cap is hit. The step cap exists so a model
 * that keeps requesting tools (buggy prompt, looping tool results, etc.)
 * can never turn one HTTP request into an unbounded number of LLM/tool
 * calls.
 */
class ChatAgent
{
    public function __construct(
        private readonly LlmClient $llm,
        private readonly ToolRegistry $tools,
        private readonly int $maxSteps = 5,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $history  Prior OpenAI-style messages (without the new user message).
     * @param  array<string, mixed>  $context  Trusted server-side context (e.g. ['user_id' => $id]) passed to every tool.
     * @return array{reply: string, session_id: string, steps: int, tool_calls: array<int, array<string, mixed>>}
     */
    public function run(string $userMessage, array $history, array $context, ?string $sessionId = null): array
    {
        $sessionId ??= (string) Str::uuid();

        $messages = array_merge(
            [['role' => 'system', 'content' => $this->systemPrompt()]],
            $history,
            [['role' => 'user', 'content' => $userMessage]],
        );

        $toolCallLog = [];

        for ($step = 1; $step <= $this->maxSteps; $step++) {
            $start = microtime(true);
            $response = $this->llm->chat($messages, $this->tools->schemas());
            $latencyMs = (int) round((microtime(true) - $start) * 1000);

            LlmCall::create([
                'user_id' => $context['user_id'] ?? null,
                'session_id' => $sessionId,
                'step' => $step,
                'model' => $this->llm->model(),
                'prompt_tokens' => $response['prompt_tokens'],
                'completion_tokens' => $response['completion_tokens'],
                'latency_ms' => $latencyMs,
                'requested_tool_call' => $response['tool_calls'] !== [],
            ]);

            if ($response['tool_calls'] === []) {
                return [
                    'reply' => (string) ($response['content'] ?? ''),
                    'session_id' => $sessionId,
                    'steps' => $step,
                    'tool_calls' => $toolCallLog,
                ];
            }

            $messages[] = [
                'role' => 'assistant',
                'content' => $response['content'],
                'tool_calls' => array_map(fn (array $call) => [
                    'id' => $call['id'],
                    'type' => 'function',
                    'function' => ['name' => $call['name'], 'arguments' => $call['arguments']],
                ], $response['tool_calls']),
            ];

            foreach ($response['tool_calls'] as $call) {
                $result = $this->executeToolCall($call, $context);
                $toolCallLog[] = ['name' => $call['name'], 'arguments' => $call['arguments'], 'result' => $result];

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $call['id'],
                    'content' => json_encode($result),
                ];
            }
        }

        return [
            'reply' => "I wasn't able to finish that within the allowed number of steps ({$this->maxSteps}). Please rephrase or simplify your request.",
            'session_id' => $sessionId,
            'steps' => $this->maxSteps,
            'tool_calls' => $toolCallLog,
        ];
    }

    /**
     * @param  array<string, mixed>  $call
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function executeToolCall(array $call, array $context): array
    {
        if (! $this->tools->has($call['name'])) {
            return ['error' => "Unknown tool '{$call['name']}'."];
        }

        $arguments = json_decode($call['arguments'], true);

        if (! is_array($arguments)) {
            return ['error' => 'Tool arguments were not valid JSON.'];
        }

        $errors = $this->tools->validate($call['name'], $arguments);

        if ($errors !== []) {
            return ['error' => 'Invalid tool arguments.', 'details' => $errors];
        }

        return $this->tools->get($call['name'])->execute($arguments, $context);
    }

    private function systemPrompt(): string
    {
        return 'You are a helpful support assistant. Use the available tools when you need '
            .'information you do not already have. Only ever look up the current '
            ."user's own orders; you cannot access anyone else's data. Keep answers concise.";
    }
}
