<?php

declare(strict_types=1);

return [
    'title' => '集成',
    'description' => '将 TryPost 连接到你的 AI 助手和自动化工具。',
    'setup' => '设置步骤',
    'examples' => '试一试',
    'examples_prompts' => '复制一个提示词开始使用。',
    'examples_workflows' => '你可以创建的一些工作流。',
    'setup_guide' => '阅读设置指南',
    'manage_keys' => '管理密钥',
    'key_admin_only' => '要连接 :name，需要工作区管理员生成此密钥。',
    'connected' => '已连接到此工作区。',
    'see_connected' => '查看已连接的应用',
    'show_config' => '查看配置',
    'package' => '包名',
    'ai' => [
        'tagline' => '在 :name 中规划和发布帖子。',
        'intro' => '让 :name 起草、安排和发布帖子，查看接下来的内容以及频道的表现。',
    ],
    'prompts' => [
        'week' => '我这周安排了哪些帖子？',
        'draft' => '起草一篇介绍我们新功能的 LinkedIn 帖子',
    ],
    'steps' => [
        'listed' => [
            'title' => '在 :name 中打开 TryPost',
            'description' => '在 TryPost 页面上点击“连接”。',
        ],
        'manual_chatgpt' => [
            'title' => '将 TryPost 添加为连接器',
            'description' => '在 ChatGPT 中开启 Developer mode，创建连接器并粘贴以下内容。ChatGPT 需要能通过公网 HTTPS 访问你的 TryPost 地址。',
        ],
        'manual_claude' => [
            'title' => '将 TryPost 添加为连接器',
            'description' => '在 Claude 中添加自定义连接器并粘贴以下内容。Claude 需要能通过公网 HTTPS 访问你的 TryPost 地址。',
        ],
        'manual_mcp' => [
            'title' => '将 TryPost 添加到你的应用',
            'description' => '在你的应用中添加 MCP 服务器，然后粘贴名称和 URL，或粘贴配置。',
        ],
        'login' => [
            'title' => '登录 TryPost',
            'description' => '选择要使用的工作区，然后点击“授权”。',
        ],
        'ask' => [
            'title' => '开始对话',
            'description' => '用你自己的话提出需求。',
        ],
        'api_key' => [
            'title' => '生成 API 密钥',
            'description' => ':name 用它访问此工作区。每个密钥只适用于一个工作区。',
        ],
        'n8n_node' => [
            'title' => '找到 TryPost 节点',
            'description' => '在 n8n 的节点面板中搜索 TryPost。如果你自行托管 n8n，请在 Settings > Community Nodes 中安装此包。',
        ],
        'n8n_credential' => [
            'title' => '添加凭据',
            'description' => '创建 TryPost API 凭据并粘贴你的密钥。',
        ],
        'n8n_credential_self_hosted' => [
            'title' => '添加凭据',
            'description' => '创建 TryPost API 凭据，粘贴你的密钥，并将 Base URL 设为此地址。',
        ],
        'n8n_build' => [
            'title' => '创建工作流',
            'description' => '添加 TryPost 节点，选择 Post > Create，然后选择频道。',
        ],
        'zapier_open' => [
            'title' => '在 Zapier 中打开 TryPost',
            'description' => '接受邀请，然后用 TryPost 新建一个 Zap。',
        ],
        'zapier_connection' => [
            'title' => '连接你的账户',
            'description' => '在 Zapier 提示时粘贴你的密钥。',
        ],
        'zapier_build' => [
            'title' => '创建 Zap',
            'description' => '选择一个 TryPost 触发器或操作。',
        ],
    ],
    'n8n' => [
        'tagline' => '用 n8n 自动处理帖子。',
        'intro' => '使用官方 TryPost 节点，在任何 n8n 工作流中创建、安排和发布帖子。n8n 的 AI Agent 也可以把它当作工具使用。',
        'examples' => [
            'sheet' => '将 Google 表格内容日历中的每一行安排在对应日期',
            'rss' => '将博客的每篇新文章加入频道队列',
            'notion' => '将每个新的 Notion 页面转为帖子草稿',
            'agent' => '让 AI Agent 撰写帖子并保存为草稿，供团队审核',
        ],
    ],
    'zapier' => [
        'tagline' => '用 Zapier 自动处理帖子。',
        'intro' => '从你常用的应用中创建帖子和创意，并在帖子发布、失败或需要审批时启动 Zap。',
        'examples' => [
            'sheet' => '将 Google 表格内容日历中的每一行安排在对应日期',
            'wordpress' => '将每篇新的 WordPress 文章加入频道队列',
            'slack' => '帖子发布失败时发送 Slack 消息',
            'trello' => '将新的 Trello 卡片变成 TryPost 中的创意',
        ],
    ],
    'mcp' => [
        'name' => '其他应用',
        'tagline' => '连接任何支持 MCP 的应用。',
        'intro' => '在 Cursor、Codex、Grok 以及任何其他支持 MCP 的应用中使用 TryPost。',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => '已收到设计',
        'title_error' => '出了点问题',
        'closing' => '此窗口将自动关闭。',
        'manual_close' => '你现在可以关闭此窗口。',
        'canva_return' => '你的设计正在传送到 TryPost。',
        'title_connected' => '已连接',
        'google_drive_ready' => 'Google Drive 已连接。请在 TryPost 中选择文件。',
        'google_photos_opening' => '正在打开 Google Photos…',
    ],
];
