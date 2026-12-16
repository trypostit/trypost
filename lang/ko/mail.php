<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => ':brand 팀에서 보냄',
        'manage_notifications' => '알림 관리',
        'signoff' => '감사합니다.',
        'team' => 'TryPost 팀',
    ],

    'account_disconnected' => [
        'subject' => ':workspace의 :platform 계정을 다시 연결해야 합니다',
        'title' => ':platform 계정을 다시 연결해야 합니다',
        'preview' => '게시물 예약을 계속하려면 :workspace의 :platform 계정을 다시 연결하세요.',
        'heading' => '계정 연결 해제됨',
        'intro' => '아래 계정이 :workspace 워크스페이스에서 연결 해제되었습니다.',
        'reasons_title' => '다음과 같은 이유일 수 있습니다:',
        'reason_expired' => '액세스 토큰이 만료되었습니다',
        'reason_revoked' => 'TryPost의 접근 권한을 취소했습니다',
        'reason_error' => '인증 오류가 발생했습니다',
        'reconnect_cta' => '계정을 다시 연결하면 예약과 발행을 계속할 수 있습니다.',
        'button' => '계정 다시 연결',
    ],

    'email_verification' => [
        'subject' => '이메일 주소를 인증하세요',
        'preview' => '이메일 주소를 인증해 주세요.',
        'greeting' => ':name님, 안녕하세요.',
        'body' => '아래 버튼을 눌러 이메일 주소를 확인해 주세요.',
        'button' => '이메일 인증',
        'ignore' => '계정을 만든 적이 없다면 이 메일을 무시하셔도 됩니다.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count명이 :network 게시물에 댓글을 남겼습니다|[0,*] :count명이 :network 게시물에 댓글을 남겼습니다',
        'title' => '게시물에 새 댓글',
        'heading' => '{1} :count명이 게시물에 댓글을 남겼습니다|[0,*] :count명이 게시물에 댓글을 남겼습니다',
        'subtitle' => '대화가 이어지도록 따끈할 때 답글을 남기세요.',
        'published_at' => '게시: :time (:timezone)',
        'post_without_text' => '텍스트 없는 게시물',
        'button' => '댓글 보기',
        'review_subject_rated' => ':channel에 새 리뷰 :stars',
        'review_subject' => ':channel에 새 리뷰',
        'review_title' => '새 리뷰',
        'review_heading_rated' => '새 리뷰 :stars',
        'review_heading' => '새 리뷰',
        'review_subtitle' => '리뷰가 따끈할 때 감사 인사나 답글을 남기세요.',
        'reviewed_at' => '리뷰: :time (:timezone)',
        'review_without_text' => '글 없는 별점',
        'review_button' => '리뷰 보기',
    ],

    'password_reset' => [
        'subject' => '비밀번호를 재설정하세요',
        'preview' => '비밀번호를 재설정하세요.',
        'greeting' => ':name님, 안녕하세요.',
        'body' => '비밀번호 재설정 요청을 받았습니다. 아래 버튼을 눌러 새 비밀번호를 만드세요.',
        'button' => '비밀번호 재설정',
        'expiry' => '이 링크는 60분 후 만료됩니다. 요청한 적이 없다면 이 메일을 무시하셔도 됩니다.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :workspace에서 게시물 :count건이 발행되지 않을 수 있습니다|[0,*] :workspace에서 게시물 :count건이 발행되지 않을 수 있습니다',
        'title' => '게시물 발행이 실패할 수 있습니다',
        'heading' => '게시물 발행이 실패할 수 있습니다',
        'intro' => '예약한 게시물을 발행하려면 워크스페이스 :workspace의 다음 계정을 다시 연결해야 합니다:',
        'posts_label' => '{1} 예약 게시물 :count건: :times (:timezone)|[0,*] 예약 게시물 :count건: :times (:timezone)',
        'reconnect_cta' => '예약한 게시물을 놓치지 않도록 지금 계정을 다시 연결하세요.',
        'button' => '계정 다시 연결',
    ],

    'post_note_added' => [
        'subject' => ':author님이 게시물에 메모를 추가했습니다',
        'title' => ':author님의 새 메모',
        'heading' => '게시물의 새 메모',
        'body' => ':author님이 :workspace 워크스페이스의 게시물에 메모를 추가했습니다.',
        'post_title' => '게시물',
        'post_without_text' => '이 게시물에는 아직 텍스트가 없습니다.',
        'button' => '메모 보기',
        'mention_everyone' => '모두',
        'mention_unknown' => '알 수 없음',
    ],
    'post_note_mentioned' => [
        'subject' => ':author님이 메모에서 회원님을 언급했습니다',
        'title' => ':author님이 회원님을 언급했습니다',
        'heading' => '메모에서 언급되었습니다',
        'body' => ':author님이 :workspace 워크스페이스의 게시물 메모에서 회원님을 언급했습니다.',
        'post_title' => '게시물',
        'post_without_text' => '이 게시물에는 아직 텍스트가 없습니다.',
        'button' => '메모 보기',
        'mention_everyone' => '모두',
        'mention_unknown' => '알 수 없음',
    ],
    'post_approval_requested' => [
        'subject' => ':name님이 게시물 승인을 요청했습니다',
        'title' => '승인이 필요한 게시물이 있습니다',
        'preview' => ':name님이 :workspace에서 승인을 요청했습니다.',
        'heading' => '승인이 필요한 게시물이 있습니다',
        'body' => ':name님(:email)이 :workspace 워크스페이스에서 승인을 요청했습니다.',
        'channel' => '채널',
        'requested_time' => '요청한 시간',
        'next_queue_slot' => '대기열의 다음 시간',
        'as_soon_as_approved' => '승인되는 즉시',
        'post_without_text' => '이 게시물에는 아직 텍스트가 없습니다.',
        'button' => '승인 대기 중인 게시물 보기',
    ],

    'post_approved' => [
        'subject' => ':name님이 게시물을 승인했습니다',
        'title' => '게시물이 승인되었습니다',
        'preview' => ':name님이 :workspace에서 게시물을 승인했습니다.',
        'heading' => '게시물이 승인되었습니다',
        'body' => ':name님이 :workspace 워크스페이스에서 게시물을 승인했습니다.',
        'channel' => '채널',
        'goes_out' => '게시 예정',
        'channel_time' => ':channel: :time',
        'publishing_now' => '지금 게시 중',
        'button' => '대기열에서 보기',
    ],

    'post_rejected' => [
        'subject' => ':name님이 게시물을 승인하지 않았습니다',
        'title' => '게시물이 승인되지 않았습니다',
        'preview' => ':name님이 게시물을 초안으로 되돌렸습니다.',
        'heading' => '게시물이 승인되지 않았습니다',
        'body' => ':name님이 :workspace 워크스페이스의 게시물을 초안으로 되돌렸습니다.',
        'channel' => '채널',
        'button' => '초안에서 보기',
    ],

    'post_preview' => [
        'no_text' => '텍스트 없는 게시물',
        'error' => '오류 내용',
    ],

    'post_publish_failed' => [
        'subject' => ':workspace에서 게시물 발행에 실패했습니다',
        'title' => '게시물 발행에 실패했습니다',
        'preview' => '게시물 발행에 실패했습니다',
        'heading' => '게시물 발행에 실패했습니다',
        'body' => ':workspace의 게시물을 게시하지 못했습니다.',
        'button' => '게시물 보기',
    ],

    'post_published' => [
        'subject' => ':workspace에서 게시물이 발행되었습니다',
        'title' => '게시물이 발행되었습니다',
        'preview' => '게시물이 정상적으로 발행되었습니다.',
        'heading' => '게시물이 발행되었습니다',
        'body' => '워크스페이스 :workspace의 게시물이 정상적으로 발행되었습니다.',
        'button' => '소셜 미디어에서 보기',
        'open_in_app' => 'TryPost에서 열기',
    ],

    'webhook_paused' => [
        'subject' => '웹훅이 일시정지됨: :endpoint',
        'title' => '반복된 실패로 웹훅이 일시정지되었습니다',
        'preview' => '연속 5회 전달에 실패한 뒤 웹훅을 일시정지했습니다.',
        'heading' => '반복된 실패로 웹훅이 일시정지되었습니다',
        'body' => '연속 5회 전달에 실패한 뒤 웹훅을 일시정지했습니다.',
        'next_steps' => 'Endpoint를 확인한 뒤 웹훅 상세 페이지에서 다시 사용하세요.',
        'button' => '웹훅 보기',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :workspace에서 :count개 계정을 재연결해야 합니다|[0,*] :workspace에서 :count개 계정을 재연결해야 합니다',
        'title' => '계정 재연결 필요',
        'heading' => '계정 재연결 필요',
        'intro' => '<strong>:workspace</strong> 워크스페이스의 다음 소셜 계정이 연결 해제되어 재연결이 필요합니다:',
        'reasons_title' => '다음과 같은 이유로 발생했을 수 있습니다:',
        'reason_expired' => '액세스 토큰 만료',
        'reason_revoked' => '플랫폼에서 TryPost에 대한 액세스를 취소함',
        'reason_changed' => '플랫폼이 인증 요구사항을 변경함',
        'reconnect_cta' => '게시물 예약 및 게시를 계속하려면 이 계정들을 재연결해 주세요.',
        'button' => '계정 재연결',
    ],

    'workspace_invite' => [
        'subject' => ':workspace에 초대되었습니다',
        'title' => ':workspace에 초대되었습니다',
        'preview' => ':workspace에 초대되었습니다',
        'heading' => '초대를 받았습니다',
        'intro' => '워크스페이스 <strong>:workspace</strong>에서 함께 일하도록 초대되었습니다.',
        'role' => '<strong>:role</strong> 역할로 초대되었습니다.',
        'roles' => ['admin' => '관리자', 'member' => '멤버', 'needs_approval' => '멤버(게시물 승인 필요)'],
        'button' => '초대 수락',
        'expiry' => '이 초대는 7일 후 만료됩니다.',
    ],

    'wallet_topped_up' => [
        'subject' => '잔액에 :amount을(를) 추가했습니다',
        'title' => '잔액이 추가되었습니다',
        'heading' => '잔액이 추가되었습니다',
        'intro' => '잔액에 :amount을(를) 추가했습니다. 현재 잔액은 :balance입니다.',
        'usage' => 'X의 게시물과 Insights는 이 잔액에서 결제됩니다. 모든 결제 내역은 잔액 내역에서 볼 수 있습니다.',
        'button' => '잔액 보기',
    ],

    'wallet_auto_topped_up' => [
        'subject' => '잔액에 :amount이(가) 자동 충전되었습니다',
        'title' => '잔액이 자동 충전되었습니다',
        'heading' => '잔액이 자동 충전되었습니다',
        'intro' => '잔액이 부족해 카드 :card에 결제하고 :amount을(를) 추가했습니다. 현재 잔액은 :balance입니다.',
        'month_total_with_limit' => '이번 달 자동 충전: :limit 중 :total',
        'month_total' => '이번 달 자동 충전: :total',
        'manage' => '자동 충전은 언제든 변경하거나 끌 수 있습니다.',
        'button' => '자동 충전 변경',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => '자동 충전 실패: 잔액을 추가하세요',
        'title' => '자동 충전에 실패했습니다',
        'heading' => '자동 충전에 실패했습니다',
        'intro' => '잔액을 충전하려고 카드에 결제하지 못해 자동 충전을 껐습니다.',
        'balance' => '현재 잔액은 :balance입니다. 잔액이 떨어지면 X의 게시물과 Insights가 멈춥니다.',
        'cta' => '계속 사용하려면 잔액을 추가한 뒤 자동 충전을 다시 켜세요.',
        'button' => '잔액 추가',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => '자동 충전 일시 중지: 월 한도에 도달했습니다',
        'title' => '월 자동 충전 한도에 도달했습니다',
        'heading' => '월 자동 충전 한도에 도달했습니다',
        'intro' => '이번 달 자동 충전 금액이 한도 :limit 중 :total이어서 다음 :amount 충전 시 한도를 넘게 됩니다. 다음 달까지 카드에 다시 결제하지 않습니다.',
        'balance' => '현재 잔액은 :balance입니다. 잔액이 떨어지면 X의 게시물과 Insights가 멈춥니다.',
        'cta' => '지금 잔액을 추가하거나 결제 설정에서 월 한도를 높이세요.',
        'button' => '잔액 추가',
    ],

    'wallet_low_balance' => [
        'subject' => '잔액이 부족합니다: :balance',
        'title' => '잔액 부족',
        'heading' => '잔액 부족',
        'intro' => '잔액은 :balance입니다. X의 게시물과 Insights는 이 잔액에서 결제됩니다.',
        'cta' => 'X의 게시물과 Insights가 계속되도록 잔액이 떨어지기 전에 추가하세요.',
        'button' => '잔액 추가',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} 예약된 X 게시물 :count개가 게시되지 않을 수 있습니다|[0,*] 예약된 X 게시물 :count개가 게시되지 않을 수 있습니다',
        'title' => '예약된 X 게시물이 게시되지 않을 수 있습니다',
        'heading' => '예약된 X 게시물이 게시되지 않을 수 있습니다',
        'intro' => '앞으로 24시간 안에 예약한 X 게시물을 게시하는 데 :cost이(가) 들지만 잔액은 :balance입니다.',
        'posts_label' => '{1} 예약된 게시물 :count개: :times(:timezone)|[0,*] 예약된 게시물 :count개: :times(:timezone)',
        'cta' => '제시간에 게시되도록 잔액을 추가하세요.',
        'button' => '잔액 추가',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} X 게시물 :count개를 게시하지 못했습니다: 잔액 부족|[0,*] X 게시물 :count개를 게시하지 못했습니다: 잔액 부족',
        'title' => 'X 게시물을 게시하지 못했습니다',
        'heading' => 'X 게시물을 게시하지 못했습니다',
        'intro' => '{1} 잔액은 :balance이고 이 X 게시물을 게시하는 데 :cost이(가) 들어 게시되지 않았습니다.|[0,*] 잔액은 :balance이고 이 X 게시물을 게시하는 데 :cost이(가) 들어 게시되지 않았습니다.',
        'cta' => '잔액을 추가한 뒤 각 게시물을 열어 “다시 시도”를 선택하세요.',
        'button' => '잔액 추가',
    ],

];
