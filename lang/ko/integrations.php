<?php

declare(strict_types=1);

return [
    'title' => '연동',
    'description' => 'TryPost를 AI와 자동화 도구에 연결하세요.',
    'setup' => '설정',
    'examples' => '사용해 보기',
    'examples_prompts' => '프롬프트를 복사해 시작하세요.',
    'examples_workflows' => '만들 수 있는 워크플로 예시입니다.',
    'setup_guide' => '설정 가이드 읽기',
    'manage_keys' => '키 관리',
    'key_admin_only' => ':name 연결에는 워크스페이스 관리자가 생성한 키가 필요합니다.',
    'connected' => '이 워크스페이스에 연결되었습니다.',
    'see_connected' => '연결된 앱 보기',
    'show_config' => '설정 보기',
    'package' => '패키지 이름',
    'ai' => [
        'tagline' => ':name에서 게시물을 계획하고 게시하세요.',
        'intro' => ':name에 게시물 작성, 예약, 게시를 요청하고 예정된 게시물과 채널 성과를 확인하세요.',
    ],
    'prompts' => [
        'week' => '이번 주에 예약된 게시물이 뭐야?',
        'draft' => '새 기능에 대한 LinkedIn 게시물 초안을 작성해 줘',
    ],
    'steps' => [
        'listed' => [
            'title' => ':name에서 TryPost 열기',
            'description' => 'TryPost 페이지에서 연결을 클릭하세요.',
        ],
        'manual_chatgpt' => [
            'title' => 'TryPost를 커넥터로 추가',
            'description' => 'ChatGPT에서 Developer mode를 켜고 커넥터를 만든 뒤 아래 값을 붙여넣으세요. ChatGPT가 공개 HTTPS로 TryPost 주소에 접근할 수 있어야 합니다.',
        ],
        'manual_claude' => [
            'title' => 'TryPost를 커넥터로 추가',
            'description' => 'Claude에서 사용자 지정 커넥터를 추가하고 아래 값을 붙여넣으세요. Claude가 공개 HTTPS로 TryPost 주소에 접근할 수 있어야 합니다.',
        ],
        'manual_mcp' => [
            'title' => '앱에 TryPost 추가',
            'description' => '앱에 MCP 서버를 추가하고 이름과 URL 또는 설정을 붙여넣으세요.',
        ],
        'login' => [
            'title' => 'TryPost에 로그인',
            'description' => '사용할 워크스페이스를 선택하고 승인을 클릭하세요.',
        ],
        'ask' => [
            'title' => '채팅 시작',
            'description' => '필요한 것을 편하게 요청하세요.',
        ],
        'api_key' => [
            'title' => 'API 키 생성',
            'description' => ':name에서 이 워크스페이스에 접근할 때 사용합니다. 키 하나는 워크스페이스 하나에서만 작동합니다.',
        ],
        'n8n_node' => [
            'title' => 'TryPost 노드 찾기',
            'description' => 'n8n 노드 패널에서 TryPost를 검색하세요. n8n을 직접 호스팅한다면 Settings > Community Nodes에서 이 패키지를 설치하세요.',
        ],
        'n8n_credential' => [
            'title' => '자격 증명 추가',
            'description' => 'TryPost API 자격 증명을 만들고 키를 붙여넣으세요.',
        ],
        'n8n_credential_self_hosted' => [
            'title' => '자격 증명 추가',
            'description' => 'TryPost API 자격 증명을 만들고 키를 붙여넣은 뒤 Base URL에 이 주소를 입력하세요.',
        ],
        'n8n_build' => [
            'title' => '워크플로 만들기',
            'description' => 'TryPost 노드를 추가하고 Post > Create를 선택한 다음 채널을 고르세요.',
        ],
        'zapier_open' => [
            'title' => 'Zapier에서 TryPost 열기',
            'description' => '초대를 수락한 다음 TryPost로 새 Zap을 시작하세요.',
        ],
        'zapier_connection' => [
            'title' => '계정 연결',
            'description' => 'Zapier가 요청하면 키를 붙여넣으세요.',
        ],
        'zapier_build' => [
            'title' => 'Zap 만들기',
            'description' => 'TryPost 트리거나 액션을 선택하세요.',
        ],
    ],
    'n8n' => [
        'tagline' => 'n8n으로 게시물을 자동화하세요.',
        'intro' => '공식 TryPost 노드로 모든 n8n 워크플로에서 게시물을 만들고 예약하고 게시하세요. n8n AI Agent도 도구로 사용할 수 있습니다.',
        'examples' => [
            'sheet' => 'Google Sheets 콘텐츠 캘린더의 각 행을 해당 날짜에 예약하기',
            'rss' => '블로그의 새 글을 채널 대기열에 추가하기',
            'notion' => '새 Notion 페이지를 게시물 초안으로 만들기',
            'agent' => 'AI Agent가 게시물을 작성하고 팀이 검토할 수 있도록 초안으로 저장하기',
        ],
    ],
    'zapier' => [
        'tagline' => 'Zapier로 게시물을 자동화하세요.',
        'intro' => '이미 사용하는 앱에서 게시물과 아이디어를 만들고, 게시물이 게시되거나 실패하거나 승인이 필요할 때 Zap을 시작하세요.',
        'examples' => [
            'sheet' => 'Google Sheets 콘텐츠 캘린더의 각 행을 해당 날짜에 예약하기',
            'wordpress' => 'WordPress의 새 글을 채널 대기열에 추가하기',
            'slack' => '게시물 게시에 실패하면 Slack 메시지 보내기',
            'trello' => '새 Trello 카드를 TryPost 아이디어로 만들기',
        ],
    ],
    'mcp' => [
        'name' => '기타 앱',
        'tagline' => 'MCP를 지원하는 앱을 연결하세요.',
        'intro' => 'Cursor, Codex, Grok 등 MCP를 지원하는 모든 앱에서 TryPost를 사용하세요.',
    ],
    'base_url' => 'Base URL',

    'media_source_popup' => [
        'title_success' => '디자인을 받았습니다',
        'title_error' => '문제가 발생했습니다',
        'closing' => '이 창은 자동으로 닫힙니다.',
        'manual_close' => '이제 이 창을 닫아도 됩니다.',
        'canva_return' => '디자인을 TryPost로 가져오는 중입니다.',
        'title_connected' => '연결됨',
        'google_drive_ready' => 'Google Drive가 연결되었습니다. TryPost에서 파일을 선택하세요.',
        'google_photos_opening' => 'Google Photos를 여는 중…',
    ],
];
