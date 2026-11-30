<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => '连接你的频道',
        'heading' => ':workspace 邀请你连接你的频道',
        'description' => '选择一个频道并登录。无需 TryPost 账号。',
        'expires' => '此链接将于:time过期。',
        'connected' => '已连接',
        'choose' => '选择频道',
        'connect_another' => '连接其他频道',
        'connect_network' => '连接 :network',
        'back' => '返回',
        'states' => [
            'expired' => ['title' => '此链接已过期'],
            'revoked' => ['title' => '此链接已被移除'],
            'unavailable' => ['title' => '此链接不可用'],
            'ask_again' => '请向发送者索取新链接。',
        ],
    ],
];
