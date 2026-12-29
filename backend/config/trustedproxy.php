<?php

// Load balancer / reverse proxy address(es) to trust, comma separated (or '*' when the app is reachable ONLY through
// the balancer). Empty = trust no proxy, the safe default when visitors connect to this server directly.
$proxies = trim((string) env('TRUSTED_PROXIES', ''));

return [
    'proxies' => $proxies === '' ? null : ($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies))),
];
