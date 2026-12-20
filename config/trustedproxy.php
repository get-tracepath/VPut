<?php

$proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('APP_TRUSTED_PROXIES', '')))));

foreach ($proxies as $proxy) {
    $parts = explode('/', $proxy);
    $ip = filter_var($parts[0], FILTER_VALIDATE_IP);
    $maxMask = str_contains($parts[0], ':') ? 128 : 32;
    if (! $ip || count($parts) > 2 || (isset($parts[1]) && (! ctype_digit($parts[1]) || (int) $parts[1] < 1 || (int) $parts[1] > $maxMask))) {
        throw new \InvalidArgumentException('APP_TRUSTED_PROXIES must contain explicit IP addresses or restricted CIDR ranges.');
    }
}

return ['proxies' => $proxies];
