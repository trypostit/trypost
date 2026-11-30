<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Підключіть свої канали',
        'heading' => ':workspace запрошує підключити ваші канали',
        'description' => 'Виберіть канал і увійдіть у нього. Обліковий запис TryPost не потрібен.',
        'expires' => 'Посилання спливає :time.',
        'connected' => 'Підключено',
        'choose' => 'Виберіть канал',
        'connect_another' => 'Підключити інший канал',
        'connect_network' => 'Підключити :network',
        'back' => 'Назад',
        'states' => [
            'expired' => ['title' => 'Термін дії посилання минув'],
            'revoked' => ['title' => 'Це посилання видалено'],
            'unavailable' => ['title' => 'Це посилання недоступне'],
            'ask_again' => 'Попросіть відправника надіслати нове посилання.',
        ],
    ],
];
