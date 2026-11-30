<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Подключите свои каналы',
        'heading' => ':workspace приглашает подключить ваши каналы',
        'description' => 'Выберите канал и войдите в него. Аккаунт TryPost не нужен.',
        'expires' => 'Ссылка истекает :time.',
        'connected' => 'Подключено',
        'choose' => 'Выберите канал',
        'connect_another' => 'Подключить другой канал',
        'connect_network' => 'Подключить :network',
        'back' => 'Назад',
        'states' => [
            'expired' => ['title' => 'Срок действия ссылки истёк'],
            'revoked' => ['title' => 'Эта ссылка удалена'],
            'unavailable' => ['title' => 'Эта ссылка недоступна'],
            'ask_again' => 'Попросите отправителя прислать новую ссылку.',
        ],
    ],
];
