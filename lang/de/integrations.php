<?php

declare(strict_types=1);

return [
    'title' => 'Integrationen',
    'description' => 'Verbinde TryPost mit deinen KI-Tools und Automationen.',
    'setup' => 'Einrichtung',
    'examples' => 'Probier es aus',
    'examples_prompts' => 'Kopier einen dieser Prompts und leg los.',
    'examples_workflows' => 'Ein paar Workflows, die du bauen kannst.',
    'setup_guide' => 'Anleitung lesen',
    'manage_keys' => 'Keys verwalten',
    'key_admin_only' => 'Um :name zu verbinden, muss ein Workspace-Admin diesen Key generieren.',
    'connected' => 'Mit diesem Workspace verbunden.',
    'see_connected' => 'Verbundene Apps ansehen',
    'show_config' => 'Konfiguration anzeigen',
    'package' => 'Paketname',
    'ai' => [
        'tagline' => 'Plane und veröffentliche Posts mit :name.',
        'intro' => 'Lass :name deine Posts entwerfen, planen und veröffentlichen, sieh nach, was ansteht, und wie deine Kanäle laufen.',
    ],
    'prompts' => [
        'week' => 'Welche Posts habe ich für diese Woche geplant?',
        'draft' => 'Entwirf einen LinkedIn-Post über unser neues Feature',
    ],
    'steps' => [
        'listed' => [
            'title' => 'Öffne TryPost in :name',
            'description' => 'Klick auf der TryPost-Seite auf „Verbinden“.',
        ],
        'manual_chatgpt' => [
            'title' => 'Füge TryPost als Connector hinzu',
            'description' => 'Aktiviere den Developer mode in ChatGPT, erstell einen Connector und füge diese Werte ein. ChatGPT muss deine TryPost-Adresse über öffentliches HTTPS erreichen können.',
        ],
        'manual_claude' => [
            'title' => 'Füge TryPost als Connector hinzu',
            'description' => 'Füge in Claude einen eigenen Connector hinzu und trag diese Werte ein. Claude muss deine TryPost-Adresse über öffentliches HTTPS erreichen können.',
        ],
        'manual_mcp' => [
            'title' => 'Füge TryPost zu deiner App hinzu',
            'description' => 'Füge in deiner App einen MCP-Server hinzu und trag Name und URL oder die Konfiguration ein.',
        ],
        'login' => [
            'title' => 'Melde dich bei TryPost an',
            'description' => 'Wähl den gewünschten Workspace und klick auf „Autorisieren“.',
        ],
        'ask' => [
            'title' => 'Starte einen Chat',
            'description' => 'Frag in deinen eigenen Worten nach dem, was du brauchst.',
        ],
        'api_key' => [
            'title' => 'Generiere einen API-Key',
            'description' => ':name greift damit auf diesen Workspace zu. Jeder Key gilt für einen Workspace.',
        ],
        'n8n_node' => [
            'title' => 'Finde den TryPost-Node',
            'description' => 'Such im Node-Panel von n8n nach TryPost. Wenn du n8n selbst hostest, installier dieses Paket unter Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'Füge deine Zugangsdaten hinzu',
            'description' => 'Erstell Zugangsdaten vom Typ TryPost API und füge deinen Key ein.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'Füge deine Zugangsdaten hinzu',
            'description' => 'Erstell Zugangsdaten vom Typ TryPost API, füge deinen Key ein und trag diese Adresse als Base URL ein.',
        ],
        'n8n_build' => [
            'title' => 'Bau deinen Workflow',
            'description' => 'Füge den TryPost-Node hinzu, wähl Post > Create und such einen Kanal aus.',
        ],
        'zapier_open' => [
            'title' => 'Öffne TryPost in Zapier',
            'description' => 'Nimm die Einladung an und starte einen neuen Zap mit TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'Verbinde dein Konto',
            'description' => 'Füge deinen Key ein, wenn Zapier danach fragt.',
        ],
        'zapier_build' => [
            'title' => 'Bau deinen Zap',
            'description' => 'Wähl einen Trigger oder eine Aktion von TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Automatisiere deine Posts mit n8n.',
        'intro' => 'Erstelle, plane und veröffentliche Posts aus jedem n8n-Workflow mit dem offiziellen TryPost-Node. Auch der AI Agent von n8n kann ihn als Tool nutzen.',
        'examples' => [
            'sheet' => 'Jede Zeile eines Redaktionsplans in Google Sheets zu ihrem Datum planen',
            'rss' => 'Jeden neuen Artikel aus deinem Blog zur Warteschlange eines Kanals hinzufügen',
            'notion' => 'Aus jeder neuen Notion-Seite einen Post-Entwurf machen',
            'agent' => 'Einen AI Agent Posts schreiben und als Entwürfe für dein Team speichern lassen',
        ],
    ],
    'zapier' => [
        'tagline' => 'Automatisiere deine Posts mit Zapier.',
        'intro' => 'Erstelle Posts und Ideen aus den Apps, die du schon nutzt, und starte einen Zap, wenn ein Post veröffentlicht wird, fehlschlägt oder eine Freigabe braucht.',
        'examples' => [
            'sheet' => 'Jede Zeile eines Redaktionsplans in Google Sheets zu ihrem Datum planen',
            'wordpress' => 'Jeden neuen WordPress-Beitrag zur Warteschlange eines Kanals hinzufügen',
            'slack' => 'Eine Slack-Nachricht senden, wenn ein Post nicht veröffentlicht werden konnte',
            'trello' => 'Aus einer neuen Trello-Karte eine Idee in TryPost machen',
        ],
    ],
    'mcp' => [
        'name' => 'Andere Apps',
        'tagline' => 'Verbinde jede App mit MCP-Unterstützung.',
        'intro' => 'Nutze TryPost in Cursor, Codex, Grok und jeder anderen App mit MCP-Unterstützung.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'Design empfangen',
        'title_error' => 'Etwas ist schiefgelaufen',
        'closing' => 'Dieses Fenster schließt sich automatisch.',
        'manual_close' => 'Du kannst dieses Fenster jetzt schließen.',
        'canva_return' => 'Dein Design ist auf dem Weg zu TryPost.',
        'title_connected' => 'Verbunden',
        'google_drive_ready' => 'Google Drive ist verbunden. Wähle deine Datei in TryPost aus.',
        'google_photos_opening' => 'Google Photos wird geöffnet …',
    ],
];
