<?php

use App\Models\Doc;
use App\Models\LlmCall;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function fakeChatCompletion(?string $content, array $toolCalls = [], int $promptTokens = 10, int $completionTokens = 5): array
{
    $message = ['role' => 'assistant', 'content' => $content];

    if ($toolCalls !== []) {
        $message['tool_calls'] = array_map(fn (array $call, int $i) => [
            'id' => $call['id'] ?? "call_{$i}",
            'type' => 'function',
            'function' => [
                'name' => $call['name'],
                'arguments' => $call['arguments'],
            ],
        ], $toolCalls, array_keys($toolCalls));
    }

    return [
        'choices' => [['message' => $message]],
        'usage' => ['prompt_tokens' => $promptTokens, 'completion_tokens' => $completionTokens],
    ];
}

it('rejects unauthenticated requests', function () {
    $this->postJson('/api/chat', ['message' => 'hi'])->assertStatus(401);
});

it('validates the message field', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/chat', [])
        ->assertStatus(422);
});

it('returns the final reply directly when the model requests no tools', function () {
    $user = User::factory()->create();

    Http::fake([
        '*/v1/chat/completions' => Http::response(fakeChatCompletion('Hello! How can I help you today?')),
    ]);

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/chat', ['message' => 'Hi there'])
        ->assertOk();

    expect($response->json('reply'))->toBe('Hello! How can I help you today?')
        ->and($response->json('steps'))->toBe(1)
        ->and($response->json('tool_calls'))->toBe([]);
});

it('sends both tool schemas to the model on every call', function () {
    Http::fake([
        '*/v1/chat/completions' => Http::response(fakeChatCompletion('ok')),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')->postJson('/api/chat', ['message' => 'hi']);

    Http::assertSent(function ($request) {
        $names = collect($request->data()['tools'])->pluck('function.name')->all();

        return in_array('search_docs', $names, true) && in_array('get_order_status', $names, true);
    });
});

it('executes the search_docs tool and uses its result in a follow-up call', function () {
    Doc::factory()->create(['title' => 'Return Policy', 'content' => 'Returns are accepted within 30 days.']);

    $user = User::factory()->create();

    Http::fakeSequence('*/v1/chat/completions')
        ->push(fakeChatCompletion(null, [['name' => 'search_docs', 'arguments' => json_encode(['query' => 'Return Policy'])]]))
        ->push(fakeChatCompletion('You can return items within 30 days.'));

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/chat', ['message' => 'What is your return policy?'])
        ->assertOk();

    expect($response->json('steps'))->toBe(2)
        ->and($response->json('tool_calls.0.name'))->toBe('search_docs')
        ->and($response->json('tool_calls.0.result.found'))->toBeTrue()
        ->and($response->json('reply'))->toBe('You can return items within 30 days.');
});

it('stops at the configured max-steps cap instead of looping forever', function () {
    Http::fake([
        '*/v1/chat/completions' => Http::response(fakeChatCompletion(null, [
            ['name' => 'search_docs', 'arguments' => json_encode(['query' => 'anything'])],
        ])),
    ]);

    $user = User::factory()->create();

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/chat', ['message' => 'loop forever please'])
        ->assertOk();

    $maxSteps = config('agent.max_steps');

    expect($response->json('steps'))->toBe($maxSteps)
        ->and($response->json('reply'))->toContain('allowed number of steps')
        ->and(LlmCall::count())->toBe($maxSteps);
});

it('handles malformed tool-call JSON arguments without crashing', function () {
    $user = User::factory()->create();

    Http::fakeSequence('*/v1/chat/completions')
        ->push(fakeChatCompletion(null, [['name' => 'search_docs', 'arguments' => '{not valid json']]))
        ->push(fakeChatCompletion('Sorry, something went wrong looking that up.'));

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/chat', ['message' => 'search for something'])
        ->assertOk();

    expect($response->json('tool_calls.0.result.error'))->toBe('Tool arguments were not valid JSON.')
        ->and($response->json('reply'))->toBe('Sorry, something went wrong looking that up.');
});

it('rejects a tool call that is missing a required argument instead of executing it', function () {
    $user = User::factory()->create();

    Http::fakeSequence('*/v1/chat/completions')
        ->push(fakeChatCompletion(null, [['name' => 'get_order_status', 'arguments' => json_encode([])]]))
        ->push(fakeChatCompletion('I need an order reference to look that up.'));

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/chat', ['message' => 'check my order'])
        ->assertOk();

    expect($response->json('tool_calls.0.result.error'))->toBe('Invalid tool arguments.')
        ->and($response->json('tool_calls.0.result.details'))->toContain("Missing required argument 'order_reference'.");
});

it('logs model, token usage, and latency for every LLM call', function () {
    $user = User::factory()->create();

    Http::fake([
        '*/v1/chat/completions' => Http::response(fakeChatCompletion('done', [], promptTokens: 42, completionTokens: 17)),
    ]);

    $this->actingAs($user, 'sanctum')->postJson('/api/chat', ['message' => 'hi'])->assertOk();

    $call = LlmCall::sole();

    expect($call->user_id)->toBe($user->id)
        ->and($call->model)->toBe(config('agent.ollama.model'))
        ->and($call->prompt_tokens)->toBe(42)
        ->and($call->completion_tokens)->toBe(17)
        ->and($call->latency_ms)->toBeGreaterThanOrEqual(0);
});

it('never lets user A read user B order status, even if the model requests it', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    Order::factory()->create(['user_id' => $bob->id, 'reference' => 'ORD-9999', 'status' => 'shipped']);

    Http::fakeSequence('*/v1/chat/completions')
        ->push(fakeChatCompletion(null, [['name' => 'get_order_status', 'arguments' => json_encode(['order_reference' => 'ORD-9999'])]]))
        ->push(fakeChatCompletion('I could not find that order on your account.'));

    $response = $this->actingAs($alice, 'sanctum')
        ->postJson('/api/chat', ['message' => 'what is the status of order ORD-9999?'])
        ->assertOk();

    expect($response->json('tool_calls.0.result.found'))->toBeFalse()
        ->and($response->json('tool_calls.0.result'))->not->toHaveKey('status')
        ->and($response->json('reply'))->not->toContain('shipped');
});
