<?php

declare(strict_types=1);

return [
    'errors' => [
        'unreachable' => 'Det gick inte att nå webbplatsen (:reason).',
        'http_status' => 'Webbplatsen svarade med en oväntad status (:status).',
        'invalid_scheme' => 'Endast http- och https-adresser stöds.',
        'missing_host' => 'Webbadressen saknar värdnamn.',
        'unresolvable_host' => 'Det gick inte att slå upp värdnamnet (:host).',
        'private_network' => 'Webbadresser till privata nätverk är inte tillåtna.',
    ],
];
