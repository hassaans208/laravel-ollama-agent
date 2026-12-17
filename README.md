# laravel-ollama-agent

A minimal, OpenAI-compatible **tool-calling agent** built on Laravel and Ollama. Demonstrates the core agent loop — model requests a tool, the server executes it under its own authorization rules, feeds the result back, repeat — with a hard step cap and full LLM call logging.

## Tool-calling loop

```mermaid
sequenceDiagram
    participant C as Client
    participant A as ChatAgent
    participant L as OllamaLlmClient (/v1/chat/completions)
    participant T as ToolRegistry

    C->>A: POST /api/chat {message}
    loop up to max_steps
        A->>L: chat(messages, tool schemas)
        L-->>A: content OR tool_calls
        A->>A: log LlmCall (model, tokens, latency)
        alt tool_calls present
            A->>T: validate(name, arguments)
            T-->>A: schema errors (if any)
            A->>T: execute(arguments, context={user_id})
            T-->>A: tool result (scoped to context.user_id)
            A->>A: append tool result message
        else plain content
            A-->>C: final reply
        end
    end
    A-->>C: capped message if max_steps exceeded
```

## Quickstart

```bash
cp .env.example .env
docker compose up --build
```

This starts:

| Service | Purpose | Port |
|---|---|---|
| `app` | Laravel API | `8000` |
| `db` | MySQL 8 | `3307` → `3306` |
| `ollama` | Pulls `qwen2.5:7b` (or set `OLLAMA_CHAT_MODEL=llama3.1:8b`) on first boot | `11434` |

On boot, `app` runs migrations and seeds two demo users (`alice@example.com`, `bob@example.com`) each with one order, plus two docs (shipping/return policy).

### Authenticating

Generate a Sanctum token for a seeded user:

```bash
docker compose exec app php artisan tinker --execute="
    echo App\Models\User::where('email', 'alice@example.com')->first()->createToken('cli')->plainTextToken;
"
```

### Chatting with the agent

```bash
curl -X POST http://localhost:8000/api/chat \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"message": "What is your return policy, and what is the status of order ORD-1001?"}'
```

Response shape:

```json
{
  "success": true,
  "reply": "Returns are accepted within 30 days... Order ORD-1001 is currently shipped.",
  "session_id": "b6c1...",
  "steps": 3,
  "tool_calls": [
    {"name": "search_docs", "arguments": "{\"query\":\"return policy\"}", "result": {"found": true, "results": [...]}},
    {"name": "get_order_status", "arguments": "{\"order_reference\":\"ORD-1001\"}", "result": {"found": true, "status": "shipped", ...}}
  ]
}
```

## Tools

- **`search_docs(query)`** — searches the seeded `docs` table (or, if `RAG_API_URL` is set, delegates to a real [`laravel-rag-ollama`](../laravel-rag-ollama) instance's `/api/ask`).
- **`get_order_status(order_reference)`** — looks up one of the *caller's own* orders.

## Security / design decisions

- **The authenticated user id is never taken from the model.** `ChatController` resolves `$request->user()->id` from the Sanctum-authenticated session and passes it as trusted `context`, completely separate from the model-supplied `arguments`. `GetOrderStatusTool::execute()` filters `Order::where('reference', ...)->where('user_id', $context['user_id'])` — even if the model is prompted or hallucinates into requesting another user's order reference, the query structurally cannot return it. [`ChatAgentTest`](tests/Feature/ChatAgentTest.php) proves this: user A asking about user B's order gets a "not found" result, never B's data.
- **A hard max-steps cap.** `ChatAgent::run()` loops at most `AGENT_MAX_STEPS` (default 5) times. A model that keeps requesting tools — through a bug, a bad prompt, or a tool that always returns something "interesting" — can never turn one request into unbounded LLM calls; the loop returns a clear capped-out message instead.
- **Tool-call arguments are validated before execution, not trusted.** `ToolRegistry::validate()` checks required keys and basic types against each tool's declared JSON schema; malformed arguments (bad JSON, missing fields) short-circuit to an error result fed back to the model rather than reaching the tool's `execute()`.
- **Every LLM call is logged.** `llm_calls` records `model`, `prompt_tokens`, `completion_tokens`, `latency_ms`, and whether a tool was requested, per step, per session — the basic observability you need to debug cost and latency in a tool-calling loop.
- **OpenAI-compatible wire format.** `OllamaLlmClient` talks to Ollama's `/v1/chat/completions` endpoint using the standard `tools`/`tool_calls` shape, so swapping in the real OpenAI API (or any other OpenAI-compatible provider) means changing the base URL and model, not the agent code.

## Testing

```bash
docker compose exec app ./vendor/bin/pest
```

(Tests run against SQLite in-memory and fake the Ollama HTTP layer with `Http::fake()`/`Http::fakeSequence()`, so no running Ollama server is needed.)

Covers: auth rejection, request validation, tool schemas sent to the model, executing a tool and feeding its result back, the max-steps cap, malformed tool-call JSON, missing required tool arguments, LLM call logging, and — the key security test — that one user can never read another user's order status through the agent.

CI (`.github/workflows/tests.yml`) runs the same suite on every push/PR.
