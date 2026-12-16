<?php

declare(strict_types=1);

return [
    'title' => 'Integraties',
    'description' => 'Koppel TryPost aan je AI-tools en automatiseringen.',
    'setup' => 'Instellen',
    'examples' => 'Probeer het uit',
    'examples_prompts' => 'Kopieer een van deze prompts om te beginnen.',
    'examples_workflows' => 'Een paar workflows die je kunt maken.',
    'setup_guide' => 'Lees de handleiding',
    'manage_keys' => 'Sleutels beheren',
    'key_admin_only' => 'Om :name te koppelen, moet een workspace-admin deze sleutel genereren.',
    'connected' => 'Gekoppeld aan deze workspace.',
    'see_connected' => 'Bekijk gekoppelde apps',
    'show_config' => 'Config tonen',
    'package' => 'Pakketnaam',
    'ai' => [
        'tagline' => 'Plan en publiceer posts vanuit :name.',
        'intro' => 'Laat :name je posts opstellen, inplannen en publiceren, en bekijk wat eraan komt en hoe je kanalen het doen.',
    ],
    'prompts' => [
        'week' => 'Welke posts heb ik voor deze week ingepland?',
        'draft' => 'Schrijf een concept voor een LinkedIn-post over onze nieuwe functie',
    ],
    'steps' => [
        'listed' => [
            'title' => 'Open TryPost in :name',
            'description' => 'Klik op de TryPost-pagina op Verbinden.',
        ],
        'manual_chatgpt' => [
            'title' => 'Voeg TryPost toe als connector',
            'description' => 'Zet Developer mode aan in ChatGPT, maak een connector en plak deze waarden. ChatGPT moet het adres van je TryPost via openbare HTTPS kunnen bereiken.',
        ],
        'manual_claude' => [
            'title' => 'Voeg TryPost toe als connector',
            'description' => 'Voeg een eigen connector toe in Claude en plak deze waarden. Claude moet het adres van je TryPost via openbare HTTPS kunnen bereiken.',
        ],
        'manual_mcp' => [
            'title' => 'Voeg TryPost toe aan je app',
            'description' => 'Voeg een MCP-server toe in je app en plak de naam en URL, of de configuratie.',
        ],
        'login' => [
            'title' => 'Log in bij TryPost',
            'description' => 'Kies de workspace die je wilt gebruiken en klik op Autoriseren.',
        ],
        'ask' => [
            'title' => 'Begin een chat',
            'description' => 'Vraag in je eigen woorden wat je nodig hebt.',
        ],
        'api_key' => [
            'title' => 'Genereer een API-sleutel',
            'description' => ':name gebruikt hem om bij deze workspace te komen. Elke sleutel werkt met één workspace.',
        ],
        'n8n_node' => [
            'title' => 'Zoek de TryPost-node',
            'description' => 'Zoek naar TryPost in het nodepaneel van n8n. Host je n8n zelf? Installeer dan dit pakket via Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'Voeg je inloggegevens toe',
            'description' => 'Maak TryPost API-inloggegevens aan en plak je sleutel.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'Voeg je inloggegevens toe',
            'description' => 'Maak TryPost API-inloggegevens aan, plak je sleutel en vul dit adres in bij Base URL.',
        ],
        'n8n_build' => [
            'title' => 'Bouw je workflow',
            'description' => 'Voeg de TryPost-node toe, kies Post > Create en selecteer een kanaal.',
        ],
        'zapier_open' => [
            'title' => 'Open TryPost in Zapier',
            'description' => 'Accepteer de uitnodiging en begin een nieuwe Zap met TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'Koppel je account',
            'description' => 'Plak je sleutel wanneer Zapier erom vraagt.',
        ],
        'zapier_build' => [
            'title' => 'Bouw je Zap',
            'description' => 'Kies een trigger of actie van TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Automatiseer je posts met n8n.',
        'intro' => 'Maak, plan en publiceer posts vanuit elke n8n-workflow met de officiële TryPost-node. Ook de AI Agent van n8n kan hem als tool gebruiken.',
        'examples' => [
            'sheet' => 'Elke rij van een contentkalender in Google Sheets op de juiste datum inplannen',
            'rss' => 'Elk nieuw artikel van je blog toevoegen aan de wachtrij van een kanaal',
            'notion' => 'Van elke nieuwe Notion-pagina een conceptpost maken',
            'agent' => 'Een AI Agent posts laten schrijven en als concept laten opslaan voor je team',
        ],
    ],
    'zapier' => [
        'tagline' => 'Automatiseer je posts met Zapier.',
        'intro' => 'Maak posts en ideeën vanuit de apps die je al gebruikt, en start een Zap wanneer een post wordt gepubliceerd, mislukt of goedkeuring nodig heeft.',
        'examples' => [
            'sheet' => 'Elke rij van een contentkalender in Google Sheets op de juiste datum inplannen',
            'wordpress' => 'Elk nieuw WordPress-bericht toevoegen aan de wachtrij van een kanaal',
            'slack' => 'Een Slack-bericht sturen wanneer een post niet gepubliceerd kan worden',
            'trello' => 'Van een nieuwe Trello-kaart een idee in TryPost maken',
        ],
    ],
    'mcp' => [
        'name' => 'Andere apps',
        'tagline' => 'Koppel elke app die MCP ondersteunt.',
        'intro' => 'Gebruik TryPost vanuit Cursor, Codex, Grok en elke andere app die MCP ondersteunt.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'Ontwerp ontvangen',
        'title_error' => 'Er is iets misgegaan',
        'closing' => 'Dit venster sluit automatisch.',
        'manual_close' => 'Je kunt dit venster nu sluiten.',
        'canva_return' => 'Je ontwerp is onderweg naar TryPost.',
        'title_connected' => 'Gekoppeld',
        'google_drive_ready' => 'Google Drive is gekoppeld. Kies je bestand in TryPost.',
        'google_photos_opening' => 'Google Photos wordt geopend…',
    ],
];
