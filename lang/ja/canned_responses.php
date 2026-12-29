<?php

declare(strict_types=1);

return [
    'title' => '保存済みの返信',
    'description' => 'チームが受信箱で挿入できる返信です。',
    'new' => '新しい返信',
    'search' => '保存済みの返信を検索...',
    'empty_title' => '保存済みの返信はまだありません',
    'empty_description' => 'よく送る返信を保存すると、ワンクリックで返信に挿入できます。',
    'no_search_results' => '検索に一致する保存済みの返信はありません',
    'try_different_search' => '別のキーワードを試すか、検索をクリアしてください。',
    'save_failed' => '返信を保存できませんでした。もう一度お試しください。',
    'actions' => [
        'edit' => '保存済みの返信を編集',
        'delete' => '保存済みの返信を削除',
    ],
    'form' => [
        'name' => '名前',
        'name_placeholder' => '例: コメントへのお礼',
        'content' => '返信',
        'content_placeholder' => '{first_name}さん、コメントありがとうございます!',
        'variables' => '返信する相手の情報に置き換わります:',
        'variable_titles' => [
            'name' => 'フルネーム',
            'first_name' => '名',
            'username' => 'ユーザー名',
        ],
    ],
    'create' => [
        'title' => '新しい保存済みの返信',
        'description' => 'よく送る返信を保存します。',
        'submit' => '保存',
    ],
    'edit' => [
        'title' => '保存済みの返信を編集',
        'description' => '変更はワークスペースの全員に反映されます。',
        'submit' => '変更を保存',
    ],
    'delete' => [
        'title' => '保存済みの返信を削除',
        'description' => '「:name」はワークスペースの全員から削除されます。',
        'confirm' => '削除',
    ],
    'picker' => [
        'open' => '保存済みの返信を開く',
        'manage' => '保存済みの返信を管理',
        'search' => '検索',
        'insert' => '挿入',
    ],
];
