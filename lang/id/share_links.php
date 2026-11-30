<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Hubungkan channel kamu',
        'heading' => ':workspace mengundangmu untuk menghubungkan channel kamu',
        'description' => 'Pilih channel lalu masuk. Kamu tidak perlu akun TryPost.',
        'expires' => 'Link ini kedaluwarsa :time.',
        'connected' => 'Terhubung',
        'choose' => 'Pilih channel',
        'connect_another' => 'Hubungkan channel lain',
        'connect_network' => 'Hubungkan :network',
        'back' => 'Kembali',
        'states' => [
            'expired' => ['title' => 'Link ini sudah kedaluwarsa'],
            'revoked' => ['title' => 'Link ini sudah dihapus'],
            'unavailable' => ['title' => 'Link ini tidak tersedia'],
            'ask_again' => 'Minta link baru ke orang yang mengirimnya.',
        ],
    ],
];
