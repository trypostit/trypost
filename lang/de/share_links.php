<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Verbinde deine Kanäle',
        'heading' => ':workspace hat dich eingeladen, deine Kanäle zu verbinden',
        'description' => 'Wähle einen Kanal und melde dich dort an. Du brauchst kein TryPost-Konto.',
        'expires' => 'Dieser Link läuft :time ab.',
        'connected' => 'Verbunden',
        'choose' => 'Kanal wählen',
        'connect_another' => 'Weiteren Kanal verbinden',
        'connect_network' => ':network verbinden',
        'back' => 'Zurück',
        'states' => [
            'expired' => ['title' => 'Dieser Link ist abgelaufen'],
            'revoked' => ['title' => 'Dieser Link wurde entfernt'],
            'unavailable' => ['title' => 'Dieser Link ist nicht verfügbar'],
            'ask_again' => 'Bitte die Person, die ihn geschickt hat, um einen neuen Link.',
        ],
    ],
];
