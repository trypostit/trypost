<?php

declare(strict_types=1);

return [
    'title' => 'Kommandopalett',
    'description' => 'Sök bland kanaler, sidor och åtgärder.',
    'placeholder' => 'Sök kanaler, sidor...',
    'path' => ':parent → :child',
    'empty' => 'Inga resultat för ":query". Prova andra sökord.',
    'groups' => [
        'recent' => 'Senaste',
        'quick_actions' => 'Snabbåtgärder',
        'navigation' => 'Navigering',
        'channels' => 'Kanaler',
        'settings' => 'Inställningar',
        'insights' => 'Insikter',
    ],
    'actions' => [
        'create_post' => 'Skapa nytt inlägg',
        'create_post_description' => 'Börja skapa ett nytt inlägg',
        'create_idea' => 'Skapa idé',
        'create_idea_description' => 'Spara en innehållsidé till senare',
        'invite_member' => 'Bjud in teammedlem',
        'invite_member_description' => 'Lägg till personer i ditt team',
        'connect_channel' => 'Anslut ny kanal',
        'connect_channel_description' => 'Lägg till ett nytt konto för sociala medier',
    ],
    'navigation' => [
        'settings' => 'Inställningar',
        'settings_description' => 'Öppna inställningar',
    ],
    'footer' => [
        'navigate' => 'Navigera',
        'select' => 'Välj',
        'close' => 'Stäng',
    ],
];
