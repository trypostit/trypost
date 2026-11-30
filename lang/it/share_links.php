<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Collega i tuoi canali',
        'heading' => ':workspace ti ha invitato a collegare i tuoi canali',
        'description' => 'Scegli un canale e accedi. Non ti serve un account TryPost.',
        'expires' => 'Questo link scade :time.',
        'connected' => 'Collegati',
        'choose' => 'Scegli un canale',
        'connect_another' => 'Collega un altro canale',
        'connect_network' => 'Collega :network',
        'back' => 'Indietro',
        'states' => [
            'expired' => ['title' => 'Questo link è scaduto'],
            'revoked' => ['title' => 'Questo link è stato rimosso'],
            'unavailable' => ['title' => 'Questo link non è disponibile'],
            'ask_again' => 'Chiedi un nuovo link a chi te l\'ha inviato.',
        ],
    ],
];
