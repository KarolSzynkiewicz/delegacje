<?php

$configured = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
)));

$defaults = array_values(array_filter([
    env('APP_URL'),
    'https://chatgpt.com',
    'https://chat.openai.com',
    'https://grok.com',
    'http://localhost',
    'http://127.0.0.1',
]));

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'mcp/*', 'oauth/*', '.well-known/*'],

    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],

    'allowed_origins' => $configured !== [] ? $configured : $defaults,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'X-Requested-With', 'MCP-Protocol-Version', 'Mcp-Session-Id', 'MCP-Session-Id'],

    'exposed_headers' => ['WWW-Authenticate', 'MCP-Session-Id', 'Mcp-Session-Id'],

    'max_age' => 0,

    'supports_credentials' => false,

];
