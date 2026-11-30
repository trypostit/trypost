<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Conecte seus canais',
        'heading' => ':workspace convidou você para conectar seus canais',
        'description' => 'Escolha um canal e entre nele. Você não precisa de uma conta no TryPost.',
        'expires' => 'Este link expira :time.',
        'connected' => 'Conectados',
        'choose' => 'Escolha um canal',
        'connect_another' => 'Conectar outro canal',
        'connect_network' => 'Conectar :network',
        'back' => 'Voltar',
        'states' => [
            'expired' => ['title' => 'Este link expirou'],
            'revoked' => ['title' => 'Este link foi removido'],
            'unavailable' => ['title' => 'Este link não está disponível'],
            'ask_again' => 'Peça um link novo a quem enviou este.',
        ],
    ],
];
