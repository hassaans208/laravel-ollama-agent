<?php

namespace App\Services\Agent\Tools;

use App\Contracts\Tool;
use App\Models\Doc;
use Illuminate\Support\Facades\Http;

/**
 * Searches the seeded `docs` table by default. If RAG_API_URL is configured,
 * delegates to the laravel-rag-ollama /api/ask endpoint instead, so this
 * agent can be pointed at a real RAG backend without changing its contract.
 */
class SearchDocsTool implements Tool
{
    public function name(): string
    {
        return 'search_docs';
    }

    public function description(): string
    {
        return 'Search the knowledge base for documentation relevant to a query. Returns short excerpts.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'The search query, e.g. a question or keywords.',
                ],
            ],
            'required' => ['query'],
        ];
    }

    public function execute(array $arguments, array $context): array
    {
        $query = (string) $arguments['query'];

        $apiUrl = config('agent.rag.api_url');

        if ($apiUrl) {
            return $this->searchViaRagApi($apiUrl, $query);
        }

        return $this->searchLocalDocs($query);
    }

    private function searchLocalDocs(string $query): array
    {
        $results = Doc::query()
            ->where('title', 'like', "%{$query}%")
            ->orWhere('content', 'like', "%{$query}%")
            ->limit(5)
            ->get(['id', 'title', 'content']);

        if ($results->isEmpty()) {
            return ['found' => false, 'results' => []];
        }

        return [
            'found' => true,
            'results' => $results->map(fn (Doc $doc) => [
                'id' => $doc->id,
                'title' => $doc->title,
                'excerpt' => str($doc->content)->limit(300)->toString(),
            ])->all(),
        ];
    }

    private function searchViaRagApi(string $apiUrl, string $query): array
    {
        $response = Http::withHeaders(array_filter([
            'X-Tenant-Key' => config('agent.rag.api_key'),
        ]))->post(rtrim($apiUrl, '/').'/api/ask', ['question' => $query]);

        if (! $response->ok()) {
            return ['found' => false, 'results' => [], 'error' => 'RAG API request failed.'];
        }

        return [
            'found' => (bool) $response->json('grounded', false),
            'answer' => $response->json('answer'),
            'results' => $response->json('citations', []),
        ];
    }
}
