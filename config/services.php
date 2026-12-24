<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Prompt Arena and submission hints: any OpenAI-compatible server (LM Studio, Ollama, a paid API)
    'arena_ai' => [
        'url' => env('ARENA_AI_URL', 'http://127.0.0.1:1234/v1'),
        'key' => env('ARENA_AI_KEY'),
        'model' => env('ARENA_AI_MODEL', 'prism-ml/bonsai-27b'),
        // "none" stops local reasoning models from thinking for minutes. Empty = do not send it.
        'reasoning_effort' => env('ARENA_AI_REASONING', 'none'),
        'temperature' => 0,
        'max_tokens' => 2000,
        'timeout' => (int) env('ARENA_AI_TIMEOUT', 180),
        'daily_limit' => (int) env('ARENA_DAILY_LIMIT', 30),
        'hint_daily_limit' => (int) env('AI_HINT_DAILY_LIMIT', 20),
    ],

    'arena_sandbox' => [
        'node' => env('ARENA_NODE', 'node'),
        'timeout' => (int) env('ARENA_SANDBOX_TIMEOUT', 60),
    ],

    // The texts of its problems, in a file of their own. See docs/codeforces-archive.md.
    'codeforces' => [
        'archive' => env('CODEFORCES_ARCHIVE', storage_path('app/private/codeforces.sqlite')),
    ],

    // For C, C++, Java, C# and Go. See docs/languages.md.
    'languages' => [
        'tools' => env('LANGUAGE_TOOLS'),
        'dotnet' => env('DOTNET_FOLDER'),
    ],

];
