<?php

$redirectDomains = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env(
        'MCP_OAUTH_REDIRECT_DOMAINS',
        'https://chatgpt.com,https://chat.openai.com,https://grok.com'
    ))
)));

return [

    /*
    |--------------------------------------------------------------------------
    | Redirect Domains
    |--------------------------------------------------------------------------
    |
    | Domeny, z których klienci MCP mogą rejestrować redirect URI.
    | Gwiazdka działa tylko lokalnie i w testach. Poza nimi * jest ignorowane
    | i obowiązuje allowlista ChatGPT / Grok.
    |
    */

    'redirect_domains' => $redirectDomains,

    'default_redirect_domains' => [
        'https://chatgpt.com',
        'https://chat.openai.com',
        'https://grok.com',
    ],

];
