<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => '채널 연결하기',
        'heading' => ':workspace에서 채널 연결을 요청했어요',
        'description' => '채널을 선택하고 로그인하세요. TryPost 계정은 필요 없어요.',
        'expires' => '이 링크는 :time 만료돼요.',
        'connected' => '연결됨',
        'choose' => '채널 선택',
        'connect_another' => '다른 채널 연결',
        'connect_network' => ':network 연결',
        'back' => '뒤로',
        'states' => [
            'expired' => ['title' => '이 링크는 만료됐어요'],
            'revoked' => ['title' => '이 링크는 삭제됐어요'],
            'unavailable' => ['title' => '이 링크를 사용할 수 없어요'],
            'ask_again' => '링크를 보낸 사람에게 새 링크를 요청하세요.',
        ],
    ],
];
