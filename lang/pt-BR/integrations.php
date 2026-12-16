<?php

declare(strict_types=1);

return [
    'title' => 'Integrações',
    'description' => 'Conecte o TryPost às suas IAs e automações.',
    'setup' => 'Configuração',
    'examples' => 'Experimente',
    'examples_prompts' => 'Copie um destes prompts para começar.',
    'examples_workflows' => 'Alguns fluxos que você pode criar.',
    'setup_guide' => 'Ler o guia de configuração',
    'manage_keys' => 'Gerenciar chaves',
    'key_admin_only' => 'Para conectar o :name, um admin do workspace precisa gerar esta chave.',
    'connected' => 'Conectado a este workspace.',
    'see_connected' => 'Ver apps conectados',
    'show_config' => 'Ver configuração',
    'package' => 'Nome do pacote',
    'ai' => [
        'tagline' => 'Planeje e publique posts pelo :name.',
        'intro' => 'Peça ao :name para escrever, agendar e publicar seus posts, ver o que vem pela frente e como seus canais estão indo.',
    ],
    'prompts' => [
        'week' => 'Quais posts tenho agendados para esta semana?',
        'draft' => 'Escreva um rascunho de post para o LinkedIn sobre nosso novo recurso',
    ],
    'steps' => [
        'listed' => [
            'title' => 'Abra o TryPost no :name',
            'description' => 'Na página do TryPost, clique em Conectar.',
        ],
        'manual_chatgpt' => [
            'title' => 'Adicione o TryPost como conector',
            'description' => 'Ative o Developer mode no ChatGPT, crie um conector e cole estes valores. O ChatGPT precisa acessar o endereço do seu TryPost por HTTPS público.',
        ],
        'manual_claude' => [
            'title' => 'Adicione o TryPost como conector',
            'description' => 'Adicione um conector personalizado no Claude e cole estes valores. O Claude precisa acessar o endereço do seu TryPost por HTTPS público.',
        ],
        'manual_mcp' => [
            'title' => 'Adicione o TryPost ao seu app',
            'description' => 'Adicione um servidor MCP no seu app e cole o nome e a URL, ou a configuração.',
        ],
        'login' => [
            'title' => 'Faça login no TryPost',
            'description' => 'Escolha o workspace que quer usar e clique em Autorizar.',
        ],
        'ask' => [
            'title' => 'Comece uma conversa',
            'description' => 'Peça o que precisa com suas palavras.',
        ],
        'api_key' => [
            'title' => 'Gere uma chave API',
            'description' => 'O :name usa a chave para acessar este workspace. Cada chave funciona com um workspace.',
        ],
        'n8n_node' => [
            'title' => 'Encontre o node do TryPost',
            'description' => 'Busque por TryPost no painel de nodes do n8n. Se você hospeda o n8n, instale este pacote em Settings > Community Nodes.',
        ],
        'n8n_credential' => [
            'title' => 'Adicione sua credencial',
            'description' => 'Crie uma credencial TryPost API e cole sua chave.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => 'Adicione sua credencial',
            'description' => 'Crie uma credencial TryPost API, cole sua chave e use este endereço no Base URL.',
        ],
        'n8n_build' => [
            'title' => 'Monte seu fluxo',
            'description' => 'Adicione o node do TryPost, escolha Post > Create e selecione um canal.',
        ],
        'zapier_open' => [
            'title' => 'Abra o TryPost no Zapier',
            'description' => 'Aceite o convite e comece um novo Zap com o TryPost.',
        ],
        'zapier_connection' => [
            'title' => 'Conecte sua conta',
            'description' => 'Quando o Zapier pedir, cole sua chave.',
        ],
        'zapier_build' => [
            'title' => 'Monte seu Zap',
            'description' => 'Escolha um gatilho ou uma ação do TryPost.',
        ],
    ],
    'n8n' => [
        'tagline' => 'Automatize seus posts com o n8n.',
        'intro' => 'Crie, agende e publique posts em qualquer fluxo do n8n com o node oficial do TryPost. O AI Agent do n8n também pode usá-lo como ferramenta.',
        'examples' => [
            'sheet' => 'Agendar cada linha de um calendário de conteúdo do Google Sheets na data dela',
            'rss' => 'Adicionar cada novo artigo do seu blog à fila de um canal',
            'notion' => 'Transformar cada nova página do Notion em um rascunho de post',
            'agent' => 'Deixar um AI Agent escrever posts e salvá-los como rascunho para o time revisar',
        ],
    ],
    'zapier' => [
        'tagline' => 'Automatize seus posts com o Zapier.',
        'intro' => 'Crie posts e ideias a partir dos apps que você já usa e inicie um Zap quando um post é publicado, falha ou precisa de aprovação.',
        'examples' => [
            'sheet' => 'Agendar cada linha de um calendário de conteúdo do Google Sheets na data dela',
            'wordpress' => 'Adicionar cada novo post do WordPress à fila de um canal',
            'slack' => 'Enviar uma mensagem no Slack quando um post falha ao publicar',
            'trello' => 'Transformar um novo cartão do Trello em uma ideia no TryPost',
        ],
    ],
    'mcp' => [
        'name' => 'Outros apps',
        'tagline' => 'Conecte qualquer app compatível com MCP.',
        'intro' => 'Use o TryPost no Cursor, Codex, Grok e em qualquer outro app compatível com MCP.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'Design recebido',
        'title_error' => 'Algo deu errado',
        'closing' => 'Esta janela será fechada automaticamente.',
        'manual_close' => 'Você já pode fechar esta janela.',
        'canva_return' => 'Seu design está a caminho do TryPost.',
        'title_connected' => 'Conectado',
        'google_drive_ready' => 'O Google Drive está conectado. Escolha seu arquivo no TryPost.',
        'google_photos_opening' => 'Abrindo o Google Photos…',
    ],
];
