<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Connectez vos chaînes',
        'heading' => ':workspace vous invite à connecter vos chaînes',
        'description' => 'Choisissez une chaîne et connectez-vous. Aucun compte TryPost n\'est nécessaire.',
        'expires' => 'Ce lien expire :time.',
        'connected' => 'Connectées',
        'choose' => 'Choisissez une chaîne',
        'connect_another' => 'Connecter une autre chaîne',
        'connect_network' => 'Connecter :network',
        'back' => 'Retour',
        'states' => [
            'expired' => ['title' => 'Ce lien a expiré'],
            'revoked' => ['title' => 'Ce lien a été supprimé'],
            'unavailable' => ['title' => 'Ce lien n\'est pas disponible'],
            'ask_again' => 'Demandez un nouveau lien à la personne qui vous l\'a envoyé.',
        ],
    ],
];
