<?php

declare(strict_types=1);

return [
    'title' => 'MCP',
    'subtitle' => 'Collega assistenti IA al tuo workspace.',
    'copy' => 'Copia',
    'name_label' => 'Nome',
    'url_label' => 'URL del server',
    'config_label' => 'Config',
    'connect_app' => 'Collega un\'app',
    'connected_description' => 'Assistenti a cui hai effettuato l’accesso. Puoi disconnettere quelli che non usi più.',
    'connected_empty_title' => 'Nessuna app connessa',
    'connected_empty' => 'Collega Claude, ChatGPT o un\'altra app per vederla qui.',
    'disconnect' => 'Scollega',
    'disconnect_title' => 'Scollega app',
    'disconnect_confirm' => 'Questo scollega l’app da TryPost. Dovrà riconnettersi prima di usare di nuovo MCP.',
    'disconnected' => 'App scollegata.',
    'copied' => 'Copiato',
    'last_used' => 'Ultimo uso',
    'never' => 'Mai',
    'connector_name' => 'TryPost',

    'authorize' => [
        'page_title' => 'Autorizza applicazione - TryPost',
        'app_title' => 'Autorizza MCP',
        'heading' => 'Autorizza :client',
        'intro' => 'Questa applicazione potrà:',
        'intro_capability' => 'Usare le funzionalità MCP disponibili.',
        'logged_in_as' => 'Accesso eseguito come:',
        'workspace' => 'Workspace:',
        'workspace_scope' => 'Questa connessione accederà solo al workspace selezionato.',
        'permissions' => 'Autorizzazioni:',
        'cancel' => 'Annulla',
        'approve' => 'Autorizza',
        'approving' => 'Autorizzazione...',
        'select_workspace' => 'Seleziona un workspace',
        'search_workspace' => 'Cerca workspace...',
        'no_workspace_found' => 'Nessun workspace trovato',
        'scope_mcp_use' => 'Usare il server MCP',
        'error_page_title' => 'Autorizzazione non riuscita - TryPost',
        'error_title' => 'Impossibile connettersi',
        'error_body' => 'Questa richiesta di autorizzazione non è valida o è scaduta. Chiudi questa finestra e riprova dal tuo client MCP.',
        'error_code' => 'Errore: :error',
    ],

    'dialog' => [
        'title' => 'Collega TryPost a :client',
        'description' => 'Ci vuole un minuto. Questa pagina si aggiorna appena ti colleghi.',
        'open' => 'Apri :client',
        'steps' => [
            'open' => 'Apri TryPost in :client e fai clic su Connetti',
            'login' => 'Accedi a TryPost e scegli il workspace',
        ],
        'waiting' => 'In attesa che la tua IA si colleghi…',
    ],
];
