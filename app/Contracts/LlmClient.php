<?php

namespace App\Contracts;

interface LlmClient
{
    /**
     * @param  array<int, array<string, mixed>>  $messages  OpenAI-style chat messages.
     * @param  array<int, array<string, mixed>>  $tools  OpenAI-style tool schemas.
     * @return array{
     *     content: ?string,
     *     tool_calls: array<int, array{id: string, name: string, arguments: string}>,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     * }
     */
    public function chat(array $messages, array $tools): array;

    public function model(): string;
}
