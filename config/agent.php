<?php

return [
    'llm' => env('AGENT_LLM', 'ollama'), // ollama|fake

    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://ollama:11434'),
        'model' => env('OLLAMA_CHAT_MODEL', 'qwen2.5:7b'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 120),
    ],

    'max_steps' => (int) env('AGENT_MAX_STEPS', 5),

    'rag' => [
        // Optional: if set, search_docs calls this RAG API instead of the local seeded `docs` table.
        'api_url' => env('RAG_API_URL'),
        'api_key' => env('RAG_API_KEY'),
    ],
];
