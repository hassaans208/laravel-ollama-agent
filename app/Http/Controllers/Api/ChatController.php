<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Agent\ChatAgent;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function __construct(private readonly ChatAgent $agent) {}

    public function send(Request $request)
    {
        $validated = $request->validate([
            'message' => 'required|string|min:1',
            'session_id' => 'nullable|string',
            'history' => 'nullable|array',
        ]);

        $result = $this->agent->run(
            userMessage: $validated['message'],
            history: $validated['history'] ?? [],
            context: ['user_id' => $request->user()->id],
            sessionId: $validated['session_id'] ?? null,
        );

        return response()->json([
            'success' => true,
            'reply' => $result['reply'],
            'session_id' => $result['session_id'],
            'steps' => $result['steps'],
            'tool_calls' => $result['tool_calls'],
        ]);
    }
}
