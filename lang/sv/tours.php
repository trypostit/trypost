<?php

declare(strict_types=1);

return [
    'tags' => [
        'new' => 'Nytt',
    ],
    'actions' => [
        'got_it' => 'Uppfattat',
        'back' => 'Tillbaka',
        'next' => 'Nästa',
        'done' => 'Klar',
        'skip' => 'Hoppa över',
    ],
    'progress' => ':current av :total',
    'publish' => [
        'views' => [
            'steps' => [
                'views' => [
                    'title' => 'Byt vy',
                    'description' => 'Planera dina inlägg i den layout som passar dig bäst.',
                ],
            ],
        ],
    ],
    'insights' => [
        'filters' => [
            'steps' => [
                'range' => [
                    'title' => 'Filtrera efter period',
                    'description' => 'Filtrera din data efter senaste dagarna eller specifika datum.',
                ],
                'channels' => [
                    'title' => 'Filtrera efter kanal',
                    'description' => 'Se siffror för en enskild kanal eller jämför flera.',
                ],
                'labels' => [
                    'title' => 'Filtrera efter etikett',
                    'description' => 'Följ en kampanj eller serie med hjälp av etiketter.',
                ],
            ],
        ],
    ],
    'mcp' => [
        'prompt' => [
            'steps' => [
                'card' => [
                    'title' => 'Du har inte anslutit någon AI ännu',
                    'description' => 'Anslut Claude eller ChatGPT för att skapa, schemalägga och analysera dina inlägg genom att bara fråga.',
                    'not_now' => 'Inte nu',
                ],
            ],
        ],
    ],
];
