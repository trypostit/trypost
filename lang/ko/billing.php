<?php

declare(strict_types=1);

return [
    'title' => '결제',

    'past_due_notice' => [
        'title' => '결제 연체',
        'description' => '구독을 활성 상태로 유지하려면 결제 수단을 업데이트하세요.',
        'cta' => '결제 수단 업데이트',
    ],

    'subscribe' => [
        'billed_monthly' => '월간 결제',
        'prices' => [
            'channels' => ['monthly' => '$19'],
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => '언제든지 업그레이드하거나 다운그레이드하세요.',
        'monthly' => '월간',
        'yearly' => '연간',
        'save_two_months' => '2개월 무료',
        'per_month' => '/월',
        'per_year' => '/년',
        'workspaces_one' => '워크스페이스 하나',
        'workspaces_unlimited' => '무제한 워크스페이스',
        'workspaces_tooltip' => '워크스페이스는 브랜드나 고객 하나를 나머지와 분리한 공간입니다. 소셜 계정, 서명, 라벨, 분석, 멤버 권한, MCP 연결을 각각 따로 가집니다.',
        'current' => '현재 요금제',
        'switch_to_yearly' => '연간으로 전환',
        'switch_to_monthly' => '월간으로 전환',
        'select' => ':plan 선택',
        'upgrade' => ':plan(으)로 업그레이드',
        'downgrade' => ':plan(으)로 다운그레이드',
        'billed_yearly_total' => '연간 결제 · :price (2개월 무료)',
        'channels_tagline' => '연결한 계정만큼만 결제하세요.',
        'socials_tagline' => '크리에이터와 소규모 브랜드에 적합.',
        'workspaces_tagline' => '에이전시와 대규모 비즈니스에 적합.',
        'everything_included' => '모두 포함',
        'features' => [
            'networks_all' => '모든 소셜 네트워크 포함',
            'networks_all_tooltip' => '한 곳에서 모두에 게시하세요.',
            'channels_included' => '소셜 계정 :count개 포함',
            'channels_included_tooltip' => '더 필요하신가요? 추가 계정마다 월 요금에 더해지며, 확정하기 전에 새 요금을 확인할 수 있습니다.',
            'channels_capped' => '소셜 계정 최대 :count개',
            'channels_capped_tooltip' => '현재 플랜은 계정 :count개까지 포함합니다. 더 연결하려면 계정당 요금이 부과되는 플랜으로 전환하세요.',
            'calendar' => '콘텐츠 캘린더',
            'ideas' => '콘텐츠 기획',
            'ideas_tooltip' => '아이디어를 적어 두고 한곳에서 정리한 뒤, 좋은 아이디어는 언제든 콘텐츠로 만드세요.',
            'calendar_tooltip' => '예약된 게시물과 게시된 게시물을 한곳에서 월별 또는 주별로 확인하세요.',
            'ai' => 'AI 글쓰기 어시스턴트',
            'ai_tooltip' => 'AI로 게시물을 쓰고, 다시 쓰고, 톤을 조정하세요. 내 언어로요.',
            'mcp' => 'Claude나 ChatGPT에서 TryPost 사용',
            'mcp_tooltip' => 'Claude, ChatGPT 또는 다른 AI를 연결하세요. 게시물 작성과 예약, 대기열 채우기, 아이디어 정리, 성장 확인을 요청할 수 있어요.',
            'repurpose' => '동영상 자동 재게시',
            'repurpose_tooltip' => 'Instagram에 동영상을 올렸나요? TryPost가 TikTok, YouTube, Facebook 등 다른 네트워크에 자동으로 재게시해요.',
            'analytics' => '고급 분석',
            'analytics_tooltip' => '총 팔로워 수처럼 모든 네트워크를 한눈에 보거나, 네트워크별·게시물별로 필터링하세요. 조회수, 도달, 좋아요, 댓글 등으로 무엇이 효과적인지 알 수 있어요.',
            'team' => '팀원 무제한',
            'team_tooltip' => '추가 비용 없이 팀에 원하는 만큼 초대하세요. 각자가 할 수 있는 일을 정하고 게시 전에 승인할 수 있습니다.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => '활성',
            'trial' => '무료 체험',
            'cancelling' => '취소됨',
            'past_due' => '연체',
        ],
        'change' => '요금제 변경',
        'subscribe' => '지금 구독하기',
        'trial_until' => ':date까지 체험',
        'cancelled' => '취소됨, :date에 종료',
        'discount_until' => ':date까지 :discount 할인',
        'discount_forever' => '매 결제 시 :discount 할인',
        'discount_once' => '다음 결제 시 :discount 할인',
    ],

    'subscription' => [
        'title' => '결제 수단',
        'default' => '기본',
        'description' => '카드나 청구 정보는 Stripe에서 업데이트하세요.',
        'no_payment_method' => '아직 등록된 결제 수단이 없습니다.',
        'expires_on' => ':date 만료',
        'manage_stripe' => 'Stripe에서 관리',
    ],

    'tabs' => [
        'plan' => '요금제',
        'payments' => '결제',
        'balance' => '잔액',
    ],

    'payments' => [
        'columns' => [
            'date' => '날짜',
            'type' => '유형',
            'amount' => '금액',
            'status' => '상태',
        ],
        'kinds' => [
            'subscription' => '구독',
            'wallet' => '잔액 충전',
        ],
        'empty_title' => '아직 결제 내역이 없습니다',
        'empty_description' => '첫 결제 후 결제 내역이 여기에 표시됩니다.',
        'paid' => '결제 완료',
        'view' => '청구서 보기',
        'invoice_unavailable' => '이 청구서를 열 수 없습니다. 다시 시도하세요.',
    ],

    'flash' => [
        'plan_changed' => '이제 :plan 요금제를 사용 중입니다.',
        'cannot_manage' => '계정 소유자만 결제를 관리할 수 있습니다.',
        'too_many_workspaces' => '워크스페이스가 :count개 있습니다. 이 요금제는 :limit개까지입니다. 전환하기 전에 나머지를 삭제하세요.',
        'subscription_required' => 'AI 기능을 사용하려면 활성 구독이 필요합니다.',
    ],

    'processing' => [
        'page_title' => '처리 중...',
        'title' => '구독을 처리하는 중',
        'description' => '계정을 설정하는 동안 잠시 기다려 주세요. 잠깐이면 됩니다.',
    ],
    'wallet' => [
        'subscription_required' => '아직 플랜이 없습니다. 잔액을 추가하려면 먼저 구독하세요.',
        'subscribe' => '지금 구독하기',
        'checkout_item' => 'TryPost 잔액: US$ :amount',
        'balance' => [
            'title' => '현재 잔액',
            'description' => 'X의 게시물과 Insights 비용에 사용됩니다.',
        ],
        'add_funds' => [
            'button' => '잔액 추가',
            'description' => ':min부터 :max까지 금액을 선택하세요.',
            'custom' => '다른 금액',
            'submit' => ':amount 추가',
            'rate_unavailable' => '사용 중인 통화로 가격을 불러오지 못했습니다. 다시 시도하세요.',
        ],
        'validation' => [
            'amount' => ':min부터 :max까지 금액을 선택하세요.',
            'threshold_required' => '충전할 잔액 기준을 입력하세요.',
            'threshold' => ':min부터 :max까지 잔액을 입력하세요.',
            'monthly_limit' => '월 한도는 :max 이하로 입력하세요.',
            'monthly_limit_below_amount' => '월 한도는 추가할 금액 이상으로 설정하세요.',
        ],
        'auto_top_up' => [
            'needs_card' => '아직 저장된 카드가 없습니다. 자동 충전을 켜려면 카드로 한 번 잔액을 추가하세요.',
            'title' => '자동 충전',
            'description' => '잔액이 부족해지면 카드로 결제해 X 게시물이 계속 게시되도록 합니다.',
            'enabled' => '자동으로 충전',
            'threshold' => '잔액이 다음보다 적을 때',
            'amount' => '추가할 금액',
            'monthly_limit' => '월 한도',
            'monthly_limit_help' => '한도 없이 사용하려면 비워 두세요.',
            'save' => '저장',
            'off' => '자동 충전이 꺼져 있습니다.',
            'rule' => '잔액이 :threshold 미만이 되면 카드에서 :amount을(를) 추가합니다.',
            'rule_limit' => '월 최대 :limit.',
            'failed' => '마지막 자동 충전이 완료되지 않아 꺼졌습니다. 카드를 확인하거나 다른 카드로 잔액을 추가한 뒤 저장하면 다시 켜집니다.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => '플랜에 채널 추가',
            'move_title' => '채널당 요금 플랜으로 전환',
            'add_description' => '현재 플랜에는 채널 :included개가 포함됩니다. 이 채널을 추가하면 :count개가 되며 월 :monthly입니다.',
            'move_description' => '현재 플랜은 채널 :included개까지 포함합니다. 더 연결하려면 채널당 요금 플랜으로 전환하세요: 채널 :count개, 월 :monthly.',
            'due_now' => '이번 결제 기간의 남은 기간에 대해 오늘 :amount를 결제합니다.',
            'load_failed' => '새 요금을 불러오지 못했습니다. 다시 시도하세요.',
            'retry' => '다시 시도',
            'add_confirm' => '추가하고 결제',
            'move_confirm' => '플랜 변경',
        ],
        'errors' => [
            'charge_refused' => '카드가 거절되어 채널이 연결되지 않았습니다. 결제 페이지에서 카드를 업데이트한 뒤 다시 시도하세요.',
            'owner_must_add' => '플랜에 채널을 더 추가할 여유가 없습니다. 더 연결하려면 :owner님이 연결해야 합니다.',
            'past_due' => '지난 결제가 실패해 아직 채널을 추가할 수 없습니다. 결제 페이지에서 카드를 업데이트한 뒤 다시 시도하세요.',
            'subscribe' => '채널을 연결하려면 먼저 플랜을 구독하세요.',
        ],
    ],
];
