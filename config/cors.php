<?php

/*
 * Cross-origin requests (ADR 0018). Only the public marketing endpoints can be called from
 * another origin, only from the marketing site's own origin(s), and never with cookies: the
 * app's session never leaves app.homeflow.be.
 */

$origins = array_values(array_filter(array_map('trim', explode(',', (string) env('MARKETING_ORIGINS', '')))));

return [
    'paths' => ['api/public/*'],
    'allowed_methods' => ['GET', 'POST'],
    'allowed_origins' => $origins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Content-Type'],
    'exposed_headers' => [],
    'max_age' => 3600,
    'supports_credentials' => false,
];
