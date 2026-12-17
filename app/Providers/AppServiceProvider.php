<?php

namespace App\Providers;

use App\Contracts\LlmClient;
use App\Services\Agent\ChatAgent;
use App\Services\Agent\OllamaLlmClient;
use App\Services\Agent\ToolRegistry;
use App\Services\Agent\Tools\GetOrderStatusTool;
use App\Services\Agent\Tools\SearchDocsTool;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LlmClient::class, fn () => new OllamaLlmClient(
            config('agent.ollama.base_url'),
            config('agent.ollama.model'),
            config('agent.ollama.timeout'),
        ));

        $this->app->singleton(ToolRegistry::class, fn () => new ToolRegistry([
            new SearchDocsTool,
            new GetOrderStatusTool,
        ]));

        $this->app->bind(ChatAgent::class, fn ($app) => new ChatAgent(
            $app->make(LlmClient::class),
            $app->make(ToolRegistry::class),
            config('agent.max_steps', 5),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
