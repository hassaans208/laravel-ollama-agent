<?php

namespace App\Services\Agent;

use App\Contracts\Tool;
use InvalidArgumentException;

class ToolRegistry
{
    /** @var array<string, Tool> */
    private array $tools = [];

    public function __construct(iterable $tools = [])
    {
        foreach ($tools as $tool) {
            $this->register($tool);
        }
    }

    public function register(Tool $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    public function get(string $name): Tool
    {
        if (! $this->has($name)) {
            throw new InvalidArgumentException("Unknown tool: {$name}");
        }

        return $this->tools[$name];
    }

    /**
     * OpenAI-compatible tool schema list for the chat completion request.
     *
     * @return array<int, array<string, mixed>>
     */
    public function schemas(): array
    {
        return collect($this->tools)->values()->map(fn (Tool $tool) => [
            'type' => 'function',
            'function' => [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->parameters(),
            ],
        ])->all();
    }

    /**
     * Validate arguments against a tool's declared JSON-schema parameters.
     * Intentionally simple (required-key presence + scalar type checking)
     * rather than a full JSON Schema implementation.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, string> Validation error messages; empty when valid.
     */
    public function validate(string $toolName, array $arguments): array
    {
        $schema = $this->get($toolName)->parameters();
        $errors = [];

        foreach ($schema['required'] ?? [] as $requiredKey) {
            if (! array_key_exists($requiredKey, $arguments)) {
                $errors[] = "Missing required argument '{$requiredKey}'.";
            }
        }

        foreach ($schema['properties'] ?? [] as $key => $definition) {
            if (! array_key_exists($key, $arguments)) {
                continue;
            }

            $expectedType = $definition['type'] ?? null;

            if ($expectedType && ! $this->matchesType($arguments[$key], $expectedType)) {
                $errors[] = "Argument '{$key}' must be of type {$expectedType}.";
            }
        }

        return $errors;
    }

    private function matchesType(mixed $value, string $type): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'array' => is_array($value),
            'object' => is_array($value),
            default => true,
        };
    }
}
