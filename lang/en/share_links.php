<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Connect your channels',
        'heading' => ':workspace invited you to connect your channels',
        'description' => 'Pick a channel and sign in to it. You don\'t need a TryPost account.',
        'expires' => 'This link expires :time.',
        'connected' => 'Connected',
        'choose' => 'Pick a channel',
        'connect_another' => 'Connect another channel',
        'connect_network' => 'Connect :network',
        'back' => 'Back',
        'states' => [
            'expired' => ['title' => 'This link has expired'],
            'revoked' => ['title' => 'This link was removed'],
            'unavailable' => ['title' => 'This link isn\'t available'],
            'ask_again' => 'Ask the person who sent it for a new link.',
        ],
    ],
];
