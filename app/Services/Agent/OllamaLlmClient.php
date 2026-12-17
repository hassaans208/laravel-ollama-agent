<?php

namespace App\Services\Agent;

use App\Contracts\LlmClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to Ollama's OpenAI-compatible /v1/chat/completions endpoint, so the
 * same request/response shape used here would also work unmodified against
 * the real OpenAI API.
 */
class OllamaLlmClient implements LlmClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly int $timeout = 120,
    ) {}

    public function model(): string
    {
        return $this->model;
    }

    public function chat(array $messages, array $tools): array
    {
        $payload = [
            'model' => $this->model,
            'messages' => $messages,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        $response = Http::timeout($this->timeout)
            ->post(rtrim($this->baseUrl, '/').'/v1/chat/completions', $payload);

        if (! $response->ok()) {
            throw new RuntimeException('LLM chat request failed: '.$response->body());
        }

        $message = $response->json('choices.0.message', []);

        $toolCalls = collect($message['tool_calls'] ?? [])->map(fn (array $call) => [
            'id' => $call['id'] ?? uniqid('call_', true),
            'name' => $call['function']['name'] ?? '',
            'arguments' => $call['function']['arguments'] ?? '{}',
        ])->all();

        return [
            'content' => $message['content'] ?? null,
            'tool_calls' => $toolCalls,
            'prompt_tokens' => (int) $response->json('usage.prompt_tokens', 0),
            'completion_tokens' => (int) $response->json('usage.completion_tokens', 0),
        ];
    }
}
