<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Kanallarını bağla',
        'heading' => ':workspace seni kanallarını bağlamaya davet etti',
        'description' => 'Bir kanal seç ve giriş yap. TryPost hesabına ihtiyacın yok.',
        'expires' => 'Bu bağlantının süresi :time doluyor.',
        'connected' => 'Bağlandı',
        'choose' => 'Bir kanal seç',
        'connect_another' => 'Başka bir kanal bağla',
        'connect_network' => ':network bağla',
        'back' => 'Geri',
        'states' => [
            'expired' => ['title' => 'Bu bağlantının süresi doldu'],
            'revoked' => ['title' => 'Bu bağlantı kaldırıldı'],
            'unavailable' => ['title' => 'Bu bağlantı kullanılamıyor'],
            'ask_again' => 'Gönderen kişiden yeni bir bağlantı iste.',
        ],
    ],
];
