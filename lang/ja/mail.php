<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => ':brandチームより送信',
        'manage_notifications' => '通知設定',
        'signoff' => 'よろしくお願いいたします。',
        'team' => 'TryPost チーム',
    ],

    'account_disconnected' => [
        'subject' => ':workspace の :platform アカウントの再接続が必要です',
        'title' => ':platform アカウントの再接続が必要です',
        'preview' => ':workspace の :platform アカウントを再接続すると、投稿の予約を続けられます。',
        'heading' => 'アカウントが切断されました',
        'intro' => '以下のアカウントがワークスペース :workspace から切断されました。',
        'reasons_title' => '考えられる原因:',
        'reason_expired' => 'アクセストークンの有効期限が切れた',
        'reason_revoked' => 'TryPost のアクセス権を取り消した',
        'reason_error' => '認証エラーが発生した',
        'reconnect_cta' => 'アカウントを再接続すると、投稿の予約と公開を続けられます。',
        'button' => 'アカウントを再接続',
    ],

    'email_verification' => [
        'subject' => 'メールアドレスを確認してください',
        'preview' => 'メールアドレスをご確認ください。',
        'greeting' => ':name さん、こんにちは。',
        'body' => '下のボタンからメールアドレスを確認してください。',
        'button' => 'メールアドレスを確認',
        'ignore' => 'アカウントを作成していない場合は、このメールを無視してください。',
    ],

    'inbox_activity' => [
        'subject' => '{1} :network の投稿に :count 人がコメントしました|[0,*] :network の投稿に :count 人がコメントしました',
        'title' => '投稿に新しいコメント',
        'heading' => '{1} 投稿に :count 人がコメントしました|[0,*] 投稿に :count 人がコメントしました',
        'subtitle' => '会話が続くよう、新しいうちに返信しましょう。',
        'published_at' => '公開日時: :time (:timezone)',
        'post_without_text' => 'テキストのない投稿',
        'button' => 'コメントを見る',
        'review_subject_rated' => ':channel に新しいレビュー :stars',
        'review_subject' => ':channel に新しいレビュー',
        'review_title' => '新しいレビュー',
        'review_heading_rated' => '新しいレビュー :stars',
        'review_heading' => '新しいレビュー',
        'review_subtitle' => 'レビューが新しいうちに、お礼や返信をしましょう。',
        'reviewed_at' => 'レビュー日時: :time (:timezone)',
        'review_without_text' => 'コメントなしの評価',
        'review_button' => 'レビューを見る',
    ],

    'password_reset' => [
        'subject' => 'パスワードを再設定してください',
        'preview' => 'パスワードを再設定してください。',
        'greeting' => ':name さん、こんにちは。',
        'body' => 'パスワード再設定のリクエストを受け取りました。下のボタンから新しいパスワードを設定してください。',
        'button' => 'パスワードを再設定',
        'expiry' => 'このリンクは 60 分で無効になります。心当たりがない場合は、このメールを無視してください。',
    ],

    'post_at_risk' => [
        'subject' => '{1} :workspace で :count 件の投稿が公開できない可能性があります|[0,*] :workspace で :count 件の投稿が公開できない可能性があります',
        'title' => '投稿が公開できない可能性があります',
        'heading' => '投稿が公開できない可能性があります',
        'intro' => '予約済みの投稿を公開するには、ワークスペース :workspace の次のアカウントを再接続する必要があります。',
        'posts_label' => '{1} :count 件の予約投稿: :times (:timezone)|[0,*] :count 件の予約投稿: :times (:timezone)',
        'reconnect_cta' => '予約投稿を逃さないよう、今すぐこれらのアカウントを再接続してください。',
        'button' => 'アカウントを再接続',
    ],

    'post_note_added' => [
        'subject' => ':author さんが投稿にメモを追加しました',
        'title' => ':author さんからの新しいメモ',
        'heading' => '投稿への新しいメモ',
        'body' => ':author さんがワークスペース :workspace の投稿にメモを追加しました。',
        'post_title' => '投稿',
        'post_without_text' => 'この投稿にはまだテキストがありません。',
        'button' => 'メモを見る',
        'mention_everyone' => '全員',
        'mention_unknown' => '不明',
    ],
    'post_note_mentioned' => [
        'subject' => ':author さんがメモであなたをメンションしました',
        'title' => ':author さんがあなたをメンションしました',
        'heading' => 'メモであなたがメンションされました',
        'body' => ':author さんがワークスペース :workspace の投稿のメモであなたをメンションしました。',
        'post_title' => '投稿',
        'post_without_text' => 'この投稿にはまだテキストがありません。',
        'button' => 'メモを見る',
        'mention_everyone' => '全員',
        'mention_unknown' => '不明',
    ],
    'post_approval_requested' => [
        'subject' => ':nameさんが投稿の承認を依頼しました',
        'title' => '承認が必要な投稿があります',
        'preview' => ':nameさんが:workspaceで承認を依頼しました。',
        'heading' => '承認が必要な投稿があります',
        'body' => ':nameさん（:email）がワークスペース「:workspace」で承認を依頼しました。',
        'channel' => 'チャンネル',
        'requested_time' => '希望時刻',
        'next_queue_slot' => 'キューの次の枠',
        'as_soon_as_approved' => '承認されしだい',
        'post_without_text' => 'この投稿にはまだテキストがありません。',
        'button' => '承認待ちの投稿を見る',
    ],

    'post_approved' => [
        'subject' => ':nameさんがあなたの投稿を承認しました',
        'title' => '投稿が承認されました',
        'preview' => ':nameさんが:workspaceであなたの投稿を承認しました。',
        'heading' => '投稿が承認されました',
        'body' => ':nameさんがワークスペース「:workspace」であなたの投稿を承認しました。',
        'channel' => 'チャンネル',
        'goes_out' => '公開予定',
        'channel_time' => ':channel：:time',
        'publishing_now' => '今すぐ公開中',
        'button' => 'キューで見る',
    ],

    'post_rejected' => [
        'subject' => ':nameさんがあなたの投稿を承認しませんでした',
        'title' => '投稿は承認されませんでした',
        'preview' => ':nameさんがあなたの投稿を下書きに戻しました。',
        'heading' => '投稿は承認されませんでした',
        'body' => ':nameさんがワークスペース「:workspace」のあなたの投稿を下書きに戻しました。',
        'channel' => 'チャンネル',
        'button' => '下書きで見る',
    ],

    'post_preview' => [
        'no_text' => 'テキストのない投稿',
        'error' => 'エラーの詳細',
    ],

    'post_publish_failed' => [
        'subject' => ':workspace で投稿の公開に失敗しました',
        'title' => '投稿の公開に失敗しました',
        'preview' => '投稿の公開に失敗しました',
        'heading' => '投稿の公開に失敗しました',
        'body' => ':workspace の投稿を公開できませんでした。',
        'button' => '投稿を見る',
    ],

    'post_published' => [
        'subject' => ':workspace で投稿が公開されました',
        'title' => '投稿が公開されました',
        'preview' => '投稿が正常に公開されました。',
        'heading' => '投稿が公開されました',
        'body' => 'ワークスペース :workspace の投稿が正常に公開されました。',
        'button' => 'SNSで投稿を見る',
        'open_in_app' => 'TryPostで開く',
    ],

    'webhook_paused' => [
        'subject' => 'Webhookを一時停止しました: :endpoint',
        'title' => '連続した失敗のためWebhookを一時停止しました',
        'preview' => '配信が5回連続で失敗したため、Webhookを一時停止しました。',
        'heading' => '連続した失敗のためWebhookを一時停止しました',
        'body' => '配信が5回連続で失敗したため、Webhookを一時停止しました。',
        'next_steps' => 'Endpointを確認し、Webhookの詳細ページから再度有効にしてください。',
        'button' => 'Webhookを見る',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :workspace で :count 件のアカウントを再接続する必要があります|[0,*] :workspace で :count 件のアカウントを再接続する必要があります',
        'title' => 'アカウントの再接続が必要です',
        'heading' => 'アカウントの再接続が必要です',
        'intro' => '<strong>:workspace</strong> ワークスペースの以下のソーシャルアカウントが接続解除されており、再接続が必要です:',
        'reasons_title' => '次の理由が考えられます:',
        'reason_expired' => 'アクセストークンの有効期限が切れた',
        'reason_revoked' => 'プラットフォーム上で TryPost へのアクセスを取り消した',
        'reason_changed' => 'プラットフォームが認証要件を変更した',
        'reconnect_cta' => '投稿のスケジュールと公開を続けるには、これらのアカウントを再接続してください。',
        'button' => 'アカウントを再接続',
    ],

    'workspace_invite' => [
        'subject' => ':workspace への招待が届いています',
        'title' => ':workspace への招待が届いています',
        'preview' => ':workspace への招待が届いています',
        'heading' => '招待が届いています',
        'intro' => 'ワークスペース <strong>:workspace</strong> での共同作業に招待されました。',
        'role' => '<strong>:role</strong> として招待されました。',
        'roles' => ['admin' => '管理者', 'member' => 'メンバー', 'needs_approval' => 'メンバー（投稿は承認が必要）'],
        'button' => '招待を承認',
        'expiry' => 'この招待は 7 日間有効です。',
    ],

    'wallet_topped_up' => [
        'subject' => '残高に :amount を追加しました',
        'title' => '残高を追加しました',
        'heading' => '残高を追加しました',
        'intro' => '残高に :amount を追加しました。現在の残高は :balance です。',
        'usage' => 'X の投稿と Insights はこの残高から支払われます。すべての支払いは残高履歴で確認できます。',
        'button' => '残高を見る',
    ],

    'wallet_auto_topped_up' => [
        'subject' => '残高に :amount を自動チャージしました',
        'title' => '残高を自動チャージしました',
        'heading' => '残高を自動チャージしました',
        'intro' => '残高が少なくなったため、カード :card に請求し、:amount を追加しました。現在の残高は :balance です。',
        'month_total_with_limit' => '今月の自動チャージ：:limit のうち :total',
        'month_total' => '今月の自動チャージ：:total',
        'manage' => '自動チャージはいつでも変更またはオフにできます。',
        'button' => '自動チャージを変更',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => '自動チャージに失敗しました：残高を追加してください',
        'title' => '自動チャージに失敗しました',
        'heading' => '自動チャージに失敗しました',
        'intro' => '残高をチャージするためのカード請求ができなかったため、自動チャージをオフにしました。',
        'balance' => '現在の残高は :balance です。なくなると、X の投稿と Insights が止まります。',
        'cta' => '続けて使えるよう残高を追加し、自動チャージをもう一度オンにしてください。',
        'button' => '残高を追加',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => '自動チャージを一時停止しました：月の上限に達しました',
        'title' => '自動チャージの月間上限に達しました',
        'heading' => '自動チャージの月間上限に達しました',
        'intro' => '今月の自動チャージは上限 :limit のうち :total に達しているため、次の :amount のチャージで上限を超えてしまいます。来月までカードへの請求は行いません。',
        'balance' => '現在の残高は :balance です。なくなると、X の投稿と Insights が止まります。',
        'cta' => '今すぐ残高を追加するか、請求設定で月間上限を引き上げてください。',
        'button' => '残高を追加',
    ],

    'wallet_low_balance' => [
        'subject' => '残高が少なくなっています：:balance',
        'title' => '残高不足',
        'heading' => '残高不足',
        'intro' => '残高は :balance です。X の投稿と Insights はこの残高から支払われます。',
        'cta' => 'X の投稿と Insights を止めないよう、なくなる前に残高を追加してください。',
        'button' => '残高を追加',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} 予約済みの X 投稿 :count 件が公開されない可能性があります|[0,*] 予約済みの X 投稿 :count 件が公開されない可能性があります',
        'title' => '予約済みの X 投稿が公開されない可能性があります',
        'heading' => '予約済みの X 投稿が公開されない可能性があります',
        'intro' => '今後 24 時間に予約した X 投稿の公開には :cost かかりますが、残高は :balance です。',
        'posts_label' => '{1} 予約済み :count 件：:times（:timezone）|[0,*] 予約済み :count 件：:times（:timezone）',
        'cta' => '予定どおり公開されるよう、残高を追加してください。',
        'button' => '残高を追加',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} X 投稿 :count 件を公開できませんでした：残高不足|[0,*] X 投稿 :count 件を公開できませんでした：残高不足',
        'title' => 'X 投稿を公開できませんでした',
        'heading' => 'X 投稿を公開できませんでした',
        'intro' => '{1} 残高は :balance で、この X 投稿の公開には :cost かかるため、公開されませんでした。|[0,*] 残高は :balance で、これらの X 投稿の公開には :cost かかるため、公開されませんでした。',
        'cta' => '残高を追加してから、各投稿を開いて「再試行」を選んでください。',
        'button' => '残高を追加',
    ],

];
