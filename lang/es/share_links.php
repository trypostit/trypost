<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Conecta tus canales',
        'heading' => ':workspace te invitó a conectar tus canales',
        'description' => 'Elige un canal e inicia sesión en él. No necesitas una cuenta de TryPost.',
        'expires' => 'Este enlace caduca :time.',
        'connected' => 'Conectados',
        'choose' => 'Elige un canal',
        'connect_another' => 'Conectar otro canal',
        'connect_network' => 'Conectar :network',
        'back' => 'Volver',
        'states' => [
            'expired' => ['title' => 'Este enlace caducó'],
            'revoked' => ['title' => 'Este enlace se eliminó'],
            'unavailable' => ['title' => 'Este enlace no está disponible'],
            'ask_again' => 'Pide un enlace nuevo a quien te lo envió.',
        ],
    ],
];
