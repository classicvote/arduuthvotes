<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | When the site runs behind a load balancer or CDN (for example Render or
    | Cloudflare), set TRUSTED_PROXIES so each voter's real IP address is used
    | for rate limiting and audit records. Use "*" only when every request
    | reaches the application through that proxy. Leave it empty locally.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
