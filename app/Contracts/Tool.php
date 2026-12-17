<?php

namespace App\Contracts;

interface Tool
{
    public function name(): string;

    public function description(): string;

    /**
     * JSON-schema-style parameter definition, OpenAI function-calling shape.
     *
     * @return array<string, mixed>
     */
    public function parameters(): array;

    /**
     * Execute the tool. $context carries trusted, server-resolved data (e.g.
     * the authenticated user id) that must never be taken from the model's
     * own arguments.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function execute(array $arguments, array $context): array;
}
