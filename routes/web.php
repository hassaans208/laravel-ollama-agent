<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'service' => 'laravel-ollama-agent',
    'docs' => 'See README.md for the /api/chat endpoint.',
]));
