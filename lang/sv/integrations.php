<?php

declare(strict_types=1);

return [
    'title' => 'Integrationer',
    'description' => 'Anslut TryPost till AI-assistenter och automationer.',
    'setup' => 'Installation',
    'examples' => 'Prova',
    'examples_prompts' => 'Kopiera en av de här prompterna för att komma igång.',
    'examples_workflows' => 'Några arbetsflöden du kan bygga.',
    'setup_guide' => 'Läs installationsguiden',
    'manage_keys' => 'Hantera nycklar',
    'key_admin_only' => 'För att ansluta :name måste en administratör för arbetsytan generera den här nyckeln.',
    'connected' => 'Ansluten till den här arbetsytan.',
    'see_connected' => 'Visa anslutna appar',
    'show_config' => 'Visa konfiguration',
    'package' => 'Paketnamn',
    'ai' => [
        'tagline' => 'Planera och publicera inlägg från :name.',
        'intro' => 'Be :name att skriva utkast, schemalägga och publicera dina inlägg, kolla vad som är på gång och se hur dina kanaler går.',
    ],
    'prompts' => [
        'week' => 'Vilka inlägg har jag schemalagda den här veckan?',
        'draft' => 'Skriv ett utkast till ett LinkedIn-inlägg om vår nya funktion',
    ],
    'steps' => [
        'listed' => [
            'title' => 'Öppna TryPost i :name',
            'description' => 'Klicka på Connect på TryPost-sidan.',
        ],
        'manual_mcp' => [
            'title' => 'Lägg till TryPost i din app',
            'description' => 'Lägg till en MCP-server i din app och klistra in namn och URL, eller konfigurationen.',
        ],
        'login' => [
            'title' => 'Logga in på TryPost',
            'description' => 'Välj den arbetsyta du vill använda och klicka på Godkänn.',
        ],
        'ask' => [
            'title' => 'Starta en chatt',
            'description' => 'Be om det du behöver med dina egna ord.',
        ],
        'api_key' => [
            'title' => 'Generera en API-nyckel',
            'description' => ':name använder den för att komma åt den här arbetsytan. Varje nyckel gäller för en arbetsyta.',
        ],
        'n8n_node' => [
            'title' => 'Hitta TryPost-noden',
            'description' => 'Sök efter TryPost i nodpanelen i n8n. Om du hostar n8n själv installerar du det här paketet under Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'Lägg till dina uppgifter',
            'description' => 'Skapa en autentiseringsuppgift för TryPost API och klistra in din nyckel.',
        ],
        'n8n_build' => [
            'title' => 'Bygg ditt arbetsflöde',
            'description' => 'Lägg till TryPost-noden, välj Post > Create och välj en kanal.',
        ],
        'zapier_open' => [
            'title' => 'Öppna TryPost på Zapier',
            'description' => 'Acceptera inbjudan och starta sedan en ny Zap med TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'Anslut ditt konto',
            'description' => 'Klistra in din nyckel när Zapier frågar efter den.',
        ],
        'zapier_build' => [
            'title' => 'Bygg din Zap',
            'description' => 'Välj en utlösare eller åtgärd för TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Automatisera dina inlägg med n8n.',
        'intro' => 'Skapa, schemalägg och publicera inlägg från vilket n8n-arbetsflöde som helst med den officiella TryPost-noden. AI-agenten i n8n kan också använda den som verktyg.',
        'examples' => [
            'sheet' => 'Schemalägg varje rad i en innehållskalender i Google Sheets på dess datum',
            'rss' => 'Lägg till varje ny artikel från din blogg i en kanals kö',
            'notion' => 'Omvandla varje ny sida i Notion till ett inläggsutkast',
            'agent' => 'Låt en AI-agent skriva inlägg och spara dem som utkast så ditt team kan granska dem',
        ],
    ],
    'zapier' => [
        'tagline' => 'Automatisera dina inlägg med Zapier.',
        'intro' => 'Skapa inlägg och idéer från apparna du redan använder och starta en Zap när ett inlägg publiceras, misslyckas eller behöver godkännas.',
        'examples' => [
            'sheet' => 'Schemalägg varje rad i en innehållskalender i Google Sheets på dess datum',
            'wordpress' => 'Lägg till varje nytt WordPress-inlägg i en kanals kö',
            'slack' => 'Skicka ett meddelande i Slack när ett inlägg inte går att publicera',
            'trello' => 'Omvandla ett nytt kort i Trello till en idé i TryPost',
        ],
    ],
    'mcp' => [
        'name' => 'Andra appar',
        'tagline' => 'Anslut vilken app som helst med stöd för MCP.',
        'intro' => 'Använd TryPost från Cursor, Codex, Grok och alla andra appar som stöder MCP.',
    ],

    'media_source_popup' => [
        'title_success' => 'Design mottagen',
        'title_error' => 'Något gick fel',
        'closing' => 'Det här fönstret stängs automatiskt.',
        'manual_close' => 'Du kan stänga det här fönstret nu.',
        'canva_return' => 'Din design är på väg till TryPost.',
        'title_connected' => 'Ansluten',
        'google_drive_ready' => 'Google Drive är ansluten. Välj din fil i TryPost.',
        'google_photos_opening' => 'Öppnar Google Photos…',
    ],
];
