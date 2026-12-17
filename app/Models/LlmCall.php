<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LlmCall extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'session_id', 'step', 'model',
        'prompt_tokens', 'completion_tokens', 'latency_ms', 'requested_tool_call',
    ];

    protected $casts = [
        'requested_tool_call' => 'boolean',
    ];
}
