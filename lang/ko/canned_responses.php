<?php

declare(strict_types=1);

return [
    'title' => '저장된 답글',
    'description' => '팀이 받은 편지함에서 넣을 수 있는 답글입니다.',
    'new' => '새 저장된 답글',
    'search' => '저장된 답글 검색...',
    'empty_title' => '저장된 답글이 아직 없습니다',
    'empty_description' => '자주 보내는 답글을 저장하고 클릭 한 번으로 넣으세요.',
    'no_search_results' => '검색과 일치하는 저장된 답글이 없습니다',
    'try_different_search' => '다른 키워드를 입력하거나 검색을 지우세요.',
    'save_failed' => '답글을 저장하지 못했습니다. 다시 시도하세요.',
    'actions' => [
        'edit' => '저장된 답글 수정',
        'delete' => '저장된 답글 삭제',
    ],
    'form' => [
        'name' => '이름',
        'name_placeholder' => '예: 댓글 감사 인사',
        'content' => '답글',
        'content_placeholder' => '{first_name}님, 댓글 감사합니다!',
        'variables' => '답글 상대의 정보로 바뀝니다:',
        'variable_titles' => [
            'name' => '전체 이름',
            'first_name' => '이름',
            'username' => '사용자 이름',
        ],
    ],
    'create' => [
        'title' => '새 저장된 답글',
        'description' => '자주 보내는 답글을 저장하세요.',
        'submit' => '저장',
    ],
    'edit' => [
        'title' => '저장된 답글 수정',
        'description' => '변경 사항은 워크스페이스의 모든 사람에게 적용됩니다.',
        'submit' => '변경 사항 저장',
    ],
    'delete' => [
        'title' => '저장된 답글 삭제',
        'description' => '":name" 답글이 워크스페이스의 모든 사람에게서 삭제됩니다.',
        'confirm' => '삭제',
    ],
    'picker' => [
        'open' => '저장된 답글 열기',
        'manage' => '저장된 답글 관리',
        'search' => '검색',
        'insert' => '넣기',
    ],
];
