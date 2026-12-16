<?php

declare(strict_types=1);

return [
    'title' => 'Integracje',
    'description' => 'Połącz TryPost ze swoją AI i automatyzacjami.',
    'setup' => 'Konfiguracja',
    'examples' => 'Wypróbuj',
    'examples_prompts' => 'Skopiuj jeden z tych promptów na początek.',
    'examples_workflows' => 'Kilka procesów, które możesz zbudować.',
    'setup_guide' => 'Przeczytaj instrukcję',
    'manage_keys' => 'Zarządzaj kluczami',
    'key_admin_only' => 'Aby połączyć :name, admin workspace\'u musi wygenerować ten klucz.',
    'connected' => 'Połączono z tym workspace\'em.',
    'see_connected' => 'Zobacz połączone aplikacje',
    'show_config' => 'Pokaż konfigurację',
    'package' => 'Nazwa pakietu',
    'ai' => [
        'tagline' => 'Planuj i publikuj posty przez :name.',
        'intro' => 'Poproś :name o napisanie, zaplanowanie i publikację postów, sprawdź najbliższe publikacje i wyniki swoich kanałów.',
    ],
    'prompts' => [
        'week' => 'Jakie posty mam zaplanowane na ten tydzień?',
        'draft' => 'Napisz szkic posta na LinkedIn o naszej nowej funkcji',
    ],
    'steps' => [
        'listed' => [
            'title' => 'Otwórz TryPost w :name',
            'description' => 'Na stronie TryPost kliknij Połącz.',
        ],
        'manual_chatgpt' => [
            'title' => 'Dodaj TryPost jako konektor',
            'description' => 'Włącz Developer mode w ChatGPT, utwórz konektor i wklej te wartości. ChatGPT musi mieć dostęp do adresu Twojego TryPost przez publiczne HTTPS.',
        ],
        'manual_claude' => [
            'title' => 'Dodaj TryPost jako konektor',
            'description' => 'Dodaj własny konektor w Claude i wklej te wartości. Claude musi mieć dostęp do adresu Twojego TryPost przez publiczne HTTPS.',
        ],
        'manual_mcp' => [
            'title' => 'Dodaj TryPost do swojej aplikacji',
            'description' => 'Dodaj serwer MCP w swojej aplikacji i wklej nazwę i adres URL albo konfigurację.',
        ],
        'login' => [
            'title' => 'Zaloguj się do TryPost',
            'description' => 'Wybierz workspace, którego chcesz używać, i kliknij Autoryzuj.',
        ],
        'ask' => [
            'title' => 'Rozpocznij czat',
            'description' => 'Poproś własnymi słowami o to, czego potrzebujesz.',
        ],
        'api_key' => [
            'title' => 'Wygeneruj klucz API',
            'description' => ':name używa go, aby uzyskać dostęp do tego workspace\'u. Każdy klucz działa z jednym workspace\'em.',
        ],
        'n8n_node' => [
            'title' => 'Znajdź węzeł TryPost',
            'description' => 'Wyszukaj TryPost w panelu węzłów n8n. Jeśli hostujesz n8n samodzielnie, zainstaluj ten pakiet w Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'Dodaj dane logowania',
            'description' => 'Utwórz dane logowania TryPost API i wklej swój klucz.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'Dodaj dane logowania',
            'description' => 'Utwórz dane logowania TryPost API, wklej swój klucz i wpisz ten adres w polu Base URL.',
        ],
        'n8n_build' => [
            'title' => 'Zbuduj swój proces',
            'description' => 'Dodaj węzeł TryPost, wybierz Post > Create i wskaż kanał.',
        ],
        'zapier_open' => [
            'title' => 'Otwórz TryPost w Zapier',
            'description' => 'Przyjmij zaproszenie i utwórz nowy Zap z TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'Połącz swoje konto',
            'description' => 'Gdy Zapier o to poprosi, wklej swój klucz.',
        ],
        'zapier_build' => [
            'title' => 'Zbuduj swój Zap',
            'description' => 'Wybierz wyzwalacz lub akcję TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Automatyzuj posty z n8n.',
        'intro' => 'Twórz, planuj i publikuj posty z dowolnego procesu n8n dzięki oficjalnemu węzłowi TryPost. AI Agent w n8n też może używać go jako narzędzia.',
        'examples' => [
            'sheet' => 'Planowanie każdego wiersza kalendarza treści z Arkuszy Google na jego datę',
            'rss' => 'Dodawanie każdego nowego artykułu z bloga do kolejki kanału',
            'notion' => 'Zamiana każdej nowej strony Notion w szkic posta',
            'agent' => 'Posty pisane przez AI Agent i zapisywane jako szkice do sprawdzenia przez zespół',
        ],
    ],
    'zapier' => [
        'tagline' => 'Automatyzuj posty z Zapier.',
        'intro' => 'Twórz posty i pomysły z aplikacji, których już używasz, i uruchamiaj Zap, gdy post zostanie opublikowany, nie uda się go opublikować lub będzie wymagał akceptacji.',
        'examples' => [
            'sheet' => 'Planowanie każdego wiersza kalendarza treści z Arkuszy Google na jego datę',
            'wordpress' => 'Dodawanie każdego nowego wpisu z WordPressa do kolejki kanału',
            'slack' => 'Wiadomość na Slacku, gdy nie uda się opublikować posta',
            'trello' => 'Zamiana nowej karty Trello w pomysł w TryPost',
        ],
    ],
    'mcp' => [
        'name' => 'Inne aplikacje',
        'tagline' => 'Połącz dowolną aplikację obsługującą MCP.',
        'intro' => 'Używaj TryPost w Cursor, Codex, Grok i każdej innej aplikacji obsługującej MCP.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'Projekt odebrany',
        'title_error' => 'Coś poszło nie tak',
        'closing' => 'To okno zamknie się automatycznie.',
        'manual_close' => 'Możesz teraz zamknąć to okno.',
        'canva_return' => 'Twój projekt jest w drodze do TryPost.',
        'title_connected' => 'Połączono',
        'google_drive_ready' => 'Połączono z Google Drive. Wybierz plik w TryPost.',
        'google_photos_opening' => 'Otwieranie Google Photos…',
    ],
];
