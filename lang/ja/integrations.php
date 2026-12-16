<?php

declare(strict_types=1);

return [
    'title' => '連携',
    'description' => 'TryPostをAIや自動化ツールに接続します。',
    'setup' => '設定手順',
    'examples' => '試してみる',
    'examples_prompts' => 'プロンプトをコピーして始めましょう。',
    'examples_workflows' => '作成できるワークフローの例です。',
    'setup_guide' => '設定ガイドを読む',
    'manage_keys' => 'キーを管理',
    'key_admin_only' => ':nameを接続するには、ワークスペースの管理者がこのキーを生成する必要があります。',
    'connected' => 'このワークスペースに接続済みです。',
    'see_connected' => '接続済みアプリを見る',
    'show_config' => '設定を表示',
    'package' => 'パッケージ名',
    'ai' => [
        'tagline' => ':nameから投稿を計画して公開できます。',
        'intro' => ':nameに投稿の下書き、予約、公開を頼んだり、今後の予定やチャンネルの成果を確認したりできます。',
    ],
    'prompts' => [
        'week' => '今週予約している投稿を教えて',
        'draft' => '新機能についてのLinkedIn投稿の下書きを作成して',
    ],
    'steps' => [
        'listed' => [
            'title' => ':nameでTryPostを開く',
            'description' => 'TryPostのページで「接続する」をクリックします。',
        ],
        'manual_chatgpt' => [
            'title' => 'TryPostをコネクタとして追加',
            'description' => 'ChatGPTでDeveloper modeをオンにし、コネクタを作成して以下の値を貼り付けます。ChatGPTが公開HTTPSでTryPostのアドレスにアクセスできる必要があります。',
        ],
        'manual_claude' => [
            'title' => 'TryPostをコネクタとして追加',
            'description' => 'Claudeでカスタムコネクタを追加し、以下の値を貼り付けます。Claudeが公開HTTPSでTryPostのアドレスにアクセスできる必要があります。',
        ],
        'manual_mcp' => [
            'title' => 'アプリにTryPostを追加',
            'description' => 'アプリにMCPサーバーを追加し、名前とURL、または設定を貼り付けます。',
        ],
        'login' => [
            'title' => 'TryPostにログイン',
            'description' => '使用するワークスペースを選び、「承認」をクリックします。',
        ],
        'ask' => [
            'title' => 'チャットを始める',
            'description' => '必要なことを自分の言葉で頼みましょう。',
        ],
        'api_key' => [
            'title' => 'APIキーを生成',
            'description' => ':nameがこのワークスペースにアクセスするために使います。1つのキーは1つのワークスペースで使えます。',
        ],
        'n8n_node' => [
            'title' => 'TryPostノードを探す',
            'description' => 'n8nのノードパネルでTryPostを検索します。n8nをセルフホストしている場合は、Settings > Community Nodesでこのパッケージをインストールします。',
        ],
        'n8n_credential' => [
            'title' => '認証情報を追加',
            'description' => 'TryPost APIの認証情報を作成し、キーを貼り付けます。',
        ],
        'n8n_credential_self_hosted' => [
            'title' => '認証情報を追加',
            'description' => 'TryPost APIの認証情報を作成し、キーを貼り付けて、Base URLにこのアドレスを設定します。',
        ],
        'n8n_build' => [
            'title' => 'ワークフローを作成',
            'description' => 'TryPostノードを追加し、Post > Createを選んでチャンネルを指定します。',
        ],
        'zapier_open' => [
            'title' => 'ZapierでTryPostを開く',
            'description' => '招待を承認してから、TryPostで新しいZapを作成します。',
        ],
        'zapier_connection' => [
            'title' => 'アカウントを接続',
            'description' => 'Zapierに求められたら、キーを貼り付けます。',
        ],
        'zapier_build' => [
            'title' => 'Zapを作成',
            'description' => 'TryPostのトリガーまたはアクションを選びます。',
        ],
    ],
    'n8n' => [
        'tagline' => 'n8nで投稿を自動化します。',
        'intro' => '公式のTryPostノードで、あらゆるn8nワークフローから投稿を作成、予約、公開できます。n8nのAI Agentもツールとして使えます。',
        'examples' => [
            'sheet' => 'Googleスプレッドシートのコンテンツカレンダーの各行を、その日付で予約する',
            'rss' => 'ブログの新しい記事をチャンネルのキューに追加する',
            'notion' => 'Notionの新しいページを、それぞれ投稿の下書きにする',
            'agent' => 'AI Agentに投稿を書かせ、チームが確認できるよう下書きとして保存する',
        ],
    ],
    'zapier' => [
        'tagline' => 'Zapierで投稿を自動化します。',
        'intro' => '普段使っているアプリから投稿やアイデアを作成し、投稿が公開されたとき、失敗したとき、承認が必要なときにZapを開始できます。',
        'examples' => [
            'sheet' => 'Googleスプレッドシートのコンテンツカレンダーの各行を、その日付で予約する',
            'wordpress' => 'WordPressの新しい記事をチャンネルのキューに追加する',
            'slack' => '投稿の公開に失敗したらSlackにメッセージを送る',
            'trello' => 'Trelloの新しいカードをTryPostのアイデアにする',
        ],
    ],
    'mcp' => [
        'name' => 'その他のアプリ',
        'tagline' => 'MCP対応のアプリを接続できます。',
        'intro' => 'Cursor、Codex、Grokなど、MCP対応のアプリからTryPostを使えます。',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => 'デザインを受け取りました',
        'title_error' => '問題が発生しました',
        'closing' => 'このウィンドウは自動的に閉じます。',
        'manual_close' => 'このウィンドウを閉じてください。',
        'canva_return' => 'デザインを TryPost に取り込んでいます。',
        'title_connected' => '接続しました',
        'google_drive_ready' => 'Google Drive に接続しました。TryPost でファイルを選んでください。',
        'google_photos_opening' => 'Google Photos を開いています…',
    ],
];
