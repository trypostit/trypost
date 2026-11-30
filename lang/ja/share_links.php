<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'チャンネルを接続',
        'heading' => ':workspace からチャンネル接続の招待が届いています',
        'description' => 'チャンネルを選んでログインしてください。TryPost のアカウントは不要です。',
        'expires' => 'このリンクの有効期限：:time',
        'connected' => '接続済み',
        'choose' => 'チャンネルを選択',
        'connect_another' => '別のチャンネルを接続',
        'connect_network' => ':network を接続',
        'back' => '戻る',
        'states' => [
            'expired' => ['title' => 'このリンクは期限切れです'],
            'revoked' => ['title' => 'このリンクは削除されました'],
            'unavailable' => ['title' => 'このリンクは利用できません'],
            'ask_again' => '送信者に新しいリンクを依頼してください。',
        ],
    ],
];
