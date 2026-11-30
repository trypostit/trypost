<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Koppel je kanalen',
        'heading' => ':workspace heeft je uitgenodigd om je kanalen te koppelen',
        'description' => 'Kies een kanaal en log daar in. Je hebt geen TryPost-account nodig.',
        'expires' => 'Deze link verloopt :time.',
        'connected' => 'Gekoppeld',
        'choose' => 'Kies een kanaal',
        'connect_another' => 'Nog een kanaal koppelen',
        'connect_network' => ':network koppelen',
        'back' => 'Terug',
        'states' => [
            'expired' => ['title' => 'Deze link is verlopen'],
            'revoked' => ['title' => 'Deze link is verwijderd'],
            'unavailable' => ['title' => 'Deze link is niet beschikbaar'],
            'ask_again' => 'Vraag de persoon die hem stuurde om een nieuwe link.',
        ],
    ],
];
