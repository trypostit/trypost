<?php

declare(strict_types=1);

return [
    'title' => 'Integraciones',
    'description' => 'Conecta TryPost a tus IA y automatizaciones.',
    'setup' => 'Configuración',
    'examples' => 'Pruébalo',
    'examples_prompts' => 'Copia uno de estos prompts para empezar.',
    'examples_workflows' => 'Algunos flujos que puedes crear.',
    'setup_guide' => 'Leer la guía de configuración',
    'manage_keys' => 'Gestionar claves',
    'key_admin_only' => 'Para conectar :name, un admin del workspace tiene que generar esta clave.',
    'connected' => 'Conectado a este workspace.',
    'see_connected' => 'Ver apps conectadas',
    'show_config' => 'Ver configuración',
    'package' => 'Nombre del paquete',
    'ai' => [
        'tagline' => 'Planifica y publica posts desde :name.',
        'intro' => 'Pide a :name que redacte, programe y publique tus posts, revise lo que viene y te cuente cómo van tus canales.',
    ],
    'prompts' => [
        'week' => '¿Qué posts tengo programados para esta semana?',
        'draft' => 'Escribe un borrador de post para LinkedIn sobre nuestra nueva función',
    ],
    'steps' => [
        'listed' => [
            'title' => 'Abre TryPost en :name',
            'description' => 'En la página de TryPost, haz clic en Conectar.',
        ],
        'manual_chatgpt' => [
            'title' => 'Añade TryPost como conector',
            'description' => 'Activa Developer mode en ChatGPT, crea un conector y pega estos valores. ChatGPT tiene que poder acceder a la dirección de tu TryPost por HTTPS público.',
        ],
        'manual_claude' => [
            'title' => 'Añade TryPost como conector',
            'description' => 'Añade un conector personalizado en Claude y pega estos valores. Claude tiene que poder acceder a la dirección de tu TryPost por HTTPS público.',
        ],
        'manual_mcp' => [
            'title' => 'Añade TryPost a tu app',
            'description' => 'Añade un servidor MCP en tu app y pega el nombre y la URL, o la configuración.',
        ],
        'login' => [
            'title' => 'Inicia sesión en TryPost',
            'description' => 'Elige el workspace que quieres usar y haz clic en Autorizar.',
        ],
        'ask' => [
            'title' => 'Empieza un chat',
            'description' => 'Pide lo que necesites con tus palabras.',
        ],
        'api_key' => [
            'title' => 'Genera una clave API',
            'description' => ':name la usa para acceder a este workspace. Cada clave funciona con un workspace.',
        ],
        'n8n_node' => [
            'title' => 'Busca el nodo de TryPost',
            'description' => 'Busca TryPost en el panel de nodos de n8n. Si alojas n8n por tu cuenta, instala este paquete en Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'Añade tu credencial',
            'description' => 'Crea una credencial TryPost API y pega tu clave.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'Añade tu credencial',
            'description' => 'Crea una credencial TryPost API, pega tu clave y usa esta dirección en Base URL.',
        ],
        'n8n_build' => [
            'title' => 'Crea tu flujo',
            'description' => 'Añade el nodo de TryPost, elige Post > Create y selecciona un canal.',
        ],
        'zapier_open' => [
            'title' => 'Abre TryPost en Zapier',
            'description' => 'Acepta la invitación y empieza un nuevo Zap con TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'Conecta tu cuenta',
            'description' => 'Cuando Zapier la pida, pega tu clave.',
        ],
        'zapier_build' => [
            'title' => 'Crea tu Zap',
            'description' => 'Elige un disparador o una acción de TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Automatiza tus posts con n8n.',
        'intro' => 'Crea, programa y publica posts desde cualquier flujo de n8n con el nodo oficial de TryPost. El AI Agent de n8n también puede usarlo como herramienta.',
        'examples' => [
            'sheet' => 'Programar cada fila de un calendario de contenido de Google Sheets en su fecha',
            'rss' => 'Añadir cada artículo nuevo de tu blog a la cola de un canal',
            'notion' => 'Convertir cada página nueva de Notion en un borrador de post',
            'agent' => 'Dejar que un AI Agent escriba posts y los guarde como borradores para que tu equipo los revise',
        ],
    ],
    'zapier' => [
        'tagline' => 'Automatiza tus posts con Zapier.',
        'intro' => 'Crea posts e ideas desde las apps que ya usas e inicia un Zap cuando un post se publica, falla o necesita aprobación.',
        'examples' => [
            'sheet' => 'Programar cada fila de un calendario de contenido de Google Sheets en su fecha',
            'wordpress' => 'Añadir cada entrada nueva de WordPress a la cola de un canal',
            'slack' => 'Enviar un mensaje de Slack cuando un post no se puede publicar',
            'trello' => 'Convertir una tarjeta nueva de Trello en una idea en TryPost',
        ],
    ],
    'mcp' => [
        'name' => 'Otras apps',
        'tagline' => 'Conecta cualquier app compatible con MCP.',
        'intro' => 'Usa TryPost desde Cursor, Codex, Grok y cualquier otra app compatible con MCP.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'Diseño recibido',
        'title_error' => 'Algo salió mal',
        'closing' => 'Esta ventana se cerrará automáticamente.',
        'manual_close' => 'Ya puedes cerrar esta ventana.',
        'canva_return' => 'Tu diseño está en camino a TryPost.',
        'title_connected' => 'Conectado',
        'google_drive_ready' => 'Google Drive está conectado. Elige tu archivo en TryPost.',
        'google_photos_opening' => 'Abriendo Google Photos…',
    ],
];
