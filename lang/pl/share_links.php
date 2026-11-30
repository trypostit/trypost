<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Połącz swoje kanały',
        'heading' => ':workspace zaprasza do połączenia kanałów',
        'description' => 'Wybierz kanał i zaloguj się do niego. Konto TryPost nie jest potrzebne.',
        'expires' => 'Ten link wygasa :time.',
        'connected' => 'Połączone',
        'choose' => 'Wybierz kanał',
        'connect_another' => 'Połącz kolejny kanał',
        'connect_network' => 'Połącz :network',
        'back' => 'Wstecz',
        'states' => [
            'expired' => ['title' => 'Ten link wygasł'],
            'revoked' => ['title' => 'Ten link został usunięty'],
            'unavailable' => ['title' => 'Ten link jest niedostępny'],
            'ask_again' => 'Poproś osobę, która go wysłała, o nowy link.',
        ],
    ],
];
