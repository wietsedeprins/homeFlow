<?php

return [
    /*
    | The reverse proxy (Caddy) in front of the app in staging and production. Without it, every
    | visitor would share the proxy's IP address (one rate limit for everybody) and Laravel would
    | not know the request came in over HTTPS. Comma-separated IPs/CIDRs, or '*' when the app
    | container is only reachable through the proxy (docker-compose.prod.yml). Empty locally.
    */
    'proxies' => env('TRUSTED_PROXIES'),
];
