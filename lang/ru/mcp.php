<?php

declare(strict_types=1);

return [
    'title' => 'MCP',
    'subtitle' => 'Подключите ИИ-ассистентов к пространству.',
    'copy' => 'Копировать',
    'name_label' => 'Имя',
    'url_label' => 'URL сервера',
    'config_label' => 'Config',
    'connect_app' => 'Подключить приложение',
    'connected_description' => 'Ассистенты, в которые вы вошли. Отключите те, которыми больше не пользуетесь.',
    'connected_empty_title' => 'Нет подключённых приложений',
    'connected_empty' => 'Подключите Claude, ChatGPT или другое приложение, чтобы увидеть его здесь.',
    'disconnect' => 'Отключить',
    'disconnect_title' => 'Отключить приложение',
    'disconnect_confirm' => 'Это выйдет из аккаунта TryPost в приложении. Нужно будет подключиться снова, чтобы снова использовать MCP.',
    'disconnected' => 'Приложение отключено.',
    'copied' => 'Скопировано',
    'last_used' => 'Последнее использование',
    'never' => 'Никогда',
    'connector_name' => 'TryPost',

    'authorize' => [
        'page_title' => 'Авторизация приложения - TryPost',
        'app_title' => 'Авторизация MCP',
        'heading' => 'Авторизовать :client',
        'intro' => 'Это приложение сможет:',
        'intro_capability' => 'Использовать доступные функции MCP.',
        'logged_in_as' => 'Вы вошли как:',
        'workspace' => 'Пространство:',
        'workspace_scope' => 'Это подключение получит доступ только к выбранному пространству.',
        'permissions' => 'Разрешения:',
        'cancel' => 'Отмена',
        'approve' => 'Разрешить',
        'approving' => 'Авторизация...',
        'select_workspace' => 'Выберите пространство',
        'search_workspace' => 'Поиск пространств...',
        'no_workspace_found' => 'Пространство не найдено',
        'scope_mcp_use' => 'Использовать сервер MCP',
        'error_page_title' => 'Ошибка авторизации - TryPost',
        'error_title' => 'Не удалось подключиться',
        'error_body' => 'Этот запрос авторизации недействителен или истек. Закройте окно и повторите подключение из клиента MCP.',
        'error_code' => 'Ошибка: :error',
    ],

    'dialog' => [
        'title' => 'Подключите TryPost к :client',
        'description' => 'Это займёт около минуты. Страница обновится, как только вы подключитесь.',
        'open' => 'Открыть :client',
        'steps' => [
            'open' => 'Откройте TryPost в :client и нажмите «Подключить»',
            'login' => 'Войдите в TryPost и выберите workspace',
        ],
        'waiting' => 'Ждём подключения вашего ИИ…',
    ],
];
