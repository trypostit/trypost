<?php

declare(strict_types=1);

return [
    'title' => 'Integrazioni',
    'description' => 'Collega TryPost alle tue IA e automazioni.',
    'setup' => 'Configurazione',
    'examples' => 'Provalo',
    'examples_prompts' => 'Copia uno di questi prompt per iniziare.',
    'examples_workflows' => 'Alcuni flussi che puoi creare.',
    'setup_guide' => 'Leggi la guida',
    'manage_keys' => 'Gestisci le chiavi',
    'key_admin_only' => 'Per collegare :name, un admin del workspace deve generare questa chiave.',
    'connected' => 'Collegato a questo workspace.',
    'see_connected' => 'Vedi le app collegate',
    'show_config' => 'Mostra configurazione',
    'package' => 'Nome del pacchetto',
    'ai' => [
        'tagline' => 'Pianifica e pubblica post da :name.',
        'intro' => 'Chiedi a :name di scrivere, programmare e pubblicare i tuoi post, di controllare cosa è in arrivo e come vanno i tuoi canali.',
    ],
    'prompts' => [
        'week' => 'Quali post ho programmato per questa settimana?',
        'draft' => 'Scrivi una bozza di post per LinkedIn sulla nostra nuova funzione',
    ],
    'steps' => [
        'listed' => [
            'title' => 'Apri TryPost in :name',
            'description' => 'Nella pagina di TryPost, fai clic su Connetti.',
        ],
        'manual_chatgpt' => [
            'title' => 'Aggiungi TryPost come connettore',
            'description' => 'Attiva Developer mode in ChatGPT, crea un connettore e incolla questi valori. ChatGPT deve poter raggiungere l\'indirizzo del tuo TryPost via HTTPS pubblico.',
        ],
        'manual_claude' => [
            'title' => 'Aggiungi TryPost come connettore',
            'description' => 'Aggiungi un connettore personalizzato in Claude e incolla questi valori. Claude deve poter raggiungere l\'indirizzo del tuo TryPost via HTTPS pubblico.',
        ],
        'manual_mcp' => [
            'title' => 'Aggiungi TryPost alla tua app',
            'description' => 'Aggiungi un server MCP nella tua app e incolla il nome e l\'URL, oppure la configurazione.',
        ],
        'login' => [
            'title' => 'Accedi a TryPost',
            'description' => 'Scegli il workspace che vuoi usare e fai clic su Autorizza.',
        ],
        'ask' => [
            'title' => 'Inizia una chat',
            'description' => 'Chiedi quello che ti serve con parole tue.',
        ],
        'api_key' => [
            'title' => 'Genera una chiave API',
            'description' => ':name la usa per accedere a questo workspace. Ogni chiave funziona con un solo workspace.',
        ],
        'n8n_node' => [
            'title' => 'Trova il nodo TryPost',
            'description' => 'Cerca TryPost nel pannello dei nodi di n8n. Se ospiti n8n in autonomia, installa questo pacchetto in Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'Aggiungi la tua credenziale',
            'description' => 'Crea una credenziale TryPost API e incolla la tua chiave.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'Aggiungi la tua credenziale',
            'description' => 'Crea una credenziale TryPost API, incolla la tua chiave e usa questo indirizzo come Base URL.',
        ],
        'n8n_build' => [
            'title' => 'Crea il tuo flusso',
            'description' => 'Aggiungi il nodo TryPost, scegli Post > Create e seleziona un canale.',
        ],
        'zapier_open' => [
            'title' => 'Apri TryPost su Zapier',
            'description' => 'Accetta l\'invito, poi crea un nuovo Zap con TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'Collega il tuo account',
            'description' => 'Quando Zapier la chiede, incolla la tua chiave.',
        ],
        'zapier_build' => [
            'title' => 'Crea il tuo Zap',
            'description' => 'Scegli un trigger o un\'azione di TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Automatizza i tuoi post con n8n.',
        'intro' => 'Crea, programma e pubblica post da qualsiasi flusso di n8n con il nodo ufficiale di TryPost. Anche l\'AI Agent di n8n può usarlo come strumento.',
        'examples' => [
            'sheet' => 'Programmare ogni riga di un calendario editoriale di Google Sheets alla sua data',
            'rss' => 'Aggiungere ogni nuovo articolo del tuo blog alla coda di un canale',
            'notion' => 'Trasformare ogni nuova pagina di Notion in una bozza di post',
            'agent' => 'Far scrivere i post a un AI Agent e salvarli come bozze da far rivedere al team',
        ],
    ],
    'zapier' => [
        'tagline' => 'Automatizza i tuoi post con Zapier.',
        'intro' => 'Crea post e idee dalle app che usi già e avvia uno Zap quando un post viene pubblicato, non riesce o richiede approvazione.',
        'examples' => [
            'sheet' => 'Programmare ogni riga di un calendario editoriale di Google Sheets alla sua data',
            'wordpress' => 'Aggiungere ogni nuovo articolo di WordPress alla coda di un canale',
            'slack' => 'Inviare un messaggio su Slack quando un post non viene pubblicato',
            'trello' => 'Trasformare una nuova scheda di Trello in un\'idea su TryPost',
        ],
    ],
    'mcp' => [
        'name' => 'Altre app',
        'tagline' => 'Collega qualsiasi app compatibile con MCP.',
        'intro' => 'Usa TryPost da Cursor, Codex, Grok e qualsiasi altra app compatibile con MCP.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'Design ricevuto',
        'title_error' => 'Qualcosa è andato storto',
        'closing' => 'Questa finestra si chiuderà automaticamente.',
        'manual_close' => 'Ora puoi chiudere questa finestra.',
        'canva_return' => 'Il tuo design sta arrivando su TryPost.',
        'title_connected' => 'Collegato',
        'google_drive_ready' => 'Google Drive è collegato. Scegli il tuo file in TryPost.',
        'google_photos_opening' => 'Apertura di Google Photos…',
    ],
];
