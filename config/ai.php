<?php

return [
    'external_enabled' => (bool) env('AI_EXTERNAL_ENABLED', false),
    'local_enabled' => (bool) env('AI_LOCAL_ENABLED', false),
    'ollama_url' => env('AI_OLLAMA_URL', 'http://127.0.0.1:11434'),
    'ollama_model' => env('AI_OLLAMA_MODEL', 'llama3.2:3b'),
    'default_external_provider' => env('AI_EXTERNAL_PROVIDER', 'none'),
];
