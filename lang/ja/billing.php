<?php

declare(strict_types=1);

return [
    'title' => 'お支払い',

    'past_due_notice' => [
        'title' => 'お支払いが延滞しています',
        'description' => 'サブスクリプションを継続するには、お支払い方法を更新してください。',
        'cta' => 'お支払いを更新',
    ],

    'subscribe' => [
        'billed_monthly' => '月払い',
        'prices' => [
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'いつでもアップグレードまたはダウングレードできます。',
        'monthly' => '月額',
        'yearly' => '年額',
        'save_two_months' => '2か月分無料',
        'per_month' => '/月',
        'per_year' => '/年',
        'workspaces_one' => 'ワークスペース 1 つ',
        'workspaces_unlimited' => '無制限のワークスペース',
        'workspaces_tooltip' => 'ワークスペースは 1 つのブランドや顧客ごとの独立した領域です。SNS アカウント、署名、ラベル、アナリティクス、メンバー権限、MCP 接続をそれぞれ個別に持ちます。',
        'current' => '現在のプラン',
        'switch_to_yearly' => '年払いに切り替え',
        'switch_to_monthly' => '月払いに切り替え',
        'select' => ':plan を選ぶ',
        'upgrade' => ':plan にアップグレード',
        'downgrade' => ':plan にダウングレード',
        'billed_yearly_total' => '年払い · :price（2か月分無料）',
        'socials_tagline' => 'クリエイターや小規模ブランド向け。',
        'workspaces_tagline' => '代理店や大規模ビジネス向け。',
        'everything_included' => 'すべて含まれます',
        'features' => [
            'networks_all' => 'すべてのSNSに対応',
            'networks_all_tooltip' => 'すべてに1か所から投稿できます。',
            'accounts_unlimited' => 'SNSアカウント無制限',
            'accounts_unlimited_tooltip' => 'アカウントはいくつでも接続できます。同じSNSの複数アカウントも可能です。例えばInstagramを3つ。',
            'calendar' => 'コンテンツカレンダー',
            'ideas' => 'コンテンツ企画',
            'ideas_tooltip' => 'アイデアをメモして1か所にまとめ、いいものはいつでもコンテンツにできます。',
            'calendar_tooltip' => '予約済み・公開済みの投稿を、月表示や週表示でまとめて確認できます。',
            'ai' => 'AIライティングアシスタント',
            'ai_tooltip' => 'AIで投稿を作成・書き直し、トーンも調整。あなたの言語で使えます。',
            'mcp' => 'ClaudeやChatGPTからTryPostを操作',
            'mcp_tooltip' => 'Claude、ChatGPT、その他のAIを接続。投稿の作成と予約、キューの補充、アイデアの整理、成長の確認を頼めます。',
            'repurpose' => '動画の自動再投稿',
            'repurpose_tooltip' => 'Instagramに動画を投稿しましたか？TryPostがTikTok、YouTube、Facebookなど他のSNSに自動で再投稿します。',
            'analytics' => '高度な分析',
            'analytics_tooltip' => 'フォロワー合計など全SNSをまとめて確認、またはSNS別・投稿別に絞り込み。再生数、リーチ、いいね、コメントなどで、何が効果的かがわかります。',
            'team' => 'チームメンバー無制限',
            'team_tooltip' => '追加料金なしで、チームに何人でも招待できます。各メンバーができることを設定し、公開前に投稿を承認できます。',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => '有効',
            'trial' => '無料トライアル',
            'cancelling' => '解約済み',
            'past_due' => '延滞',
        ],
        'change' => 'プランを変更',
        'subscribe' => '今すぐ申し込む',
        'trial_until' => ':dateまでトライアル',
        'cancelled' => '解約済み、:dateに終了',
        'discount_until' => ':dateまで:discount割引',
        'discount_forever' => '毎回の支払いで:discount割引',
        'discount_once' => '次回の支払いで:discount割引',
    ],

    'subscription' => [
        'title' => 'お支払い方法',
        'default' => 'デフォルト',
        'description' => 'カードや請求情報は Stripe で更新できます。',
        'no_payment_method' => 'まだ登録されたお支払い方法がありません。',
        'expires_on' => '有効期限 :date',
        'manage_stripe' => 'Stripe で管理',
    ],

    'tabs' => [
        'plan' => 'プラン',
        'invoices' => '請求書',
        'balance' => '残高',
    ],

    'invoices' => [
        'columns' => [
            'date' => '日付',
            'amount' => '金額',
            'status' => 'ステータス',
        ],
        'empty_title' => '請求書はまだありません',
        'empty_description' => '初回のお支払い後、請求書がここに表示されます。',
        'paid' => '支払い済み',
        'download' => '請求書をダウンロード',
    ],

    'flash' => [
        'plan_changed' => ':plan プランに変更されました。',
        'cannot_manage' => 'お支払いを管理できるのはアカウントのオーナーのみです。',
        'too_many_workspaces' => 'ワークスペースが :count あります。このプランは :limit までです。切り替える前に余分なものを削除してください。',
        'subscription_required' => 'AI 機能を使用するには有効なサブスクリプションが必要です。',
    ],

    'processing' => [
        'page_title' => '処理中...',
        'title' => 'サブスクリプションを処理しています',
        'description' => 'アカウントを設定していますので、しばらくお待ちください。すぐに完了します。',
    ],
    'wallet' => [
        'subscription_required' => '有効なサブスクリプションがまだありません。X への投稿用に残高を追加するには、プランに申し込んでください。',
        'subscribe' => '今すぐ申し込む',
        'banner' => [
            'owner_unsubscribed' => '残高がなくなったため、X への投稿を公開できません。残高を追加するには、先にプランに申し込んでください。',
            'subscribe' => '今すぐ申し込む',
            'owner' => '残高がなくなったため、X への投稿を公開できません。',
            'member' => '残高がなくなったため、X への投稿を公開できません。:owner が残高を追加できます。',
            'add_funds' => '残高を追加',
        ],
        'checkout_item' => 'TryPost残高：:amount米ドル',
        'balance' => [
            'title' => '現在の残高',
            'description' => 'Xでの投稿とInsightsの料金に充てられます。',
        ],
        'add_funds' => [
            'button' => '残高を追加',
            'description' => ':minから:maxまでの金額を選んでください。Stripeでカード払いします。',
            'custom' => 'その他の金額',
            'submit' => ':amountを追加',
            'charge_in_reais' => ':amountをお支払いいただきます。',
            'rate_unavailable' => 'レアルで請求するための為替レートを取得できませんでした。もう一度お試しください。',
        ],
        'validation' => [
            'amount' => ':minから:maxまでの金額を選んでください。',
            'threshold_required' => 'チャージを始める残高を入力してください。',
            'threshold' => ':minから:maxまでの残高を入力してください。',
            'monthly_limit' => '月間上限は:max以下で入力してください。',
            'monthly_limit_below_amount' => '月間上限は追加する金額以上にしてください。',
        ],
        'auto_top_up' => [
            'needs_card' => 'カードがまだ保存されていません。自動チャージをオンにするには、一度カードで残高を追加してください。',
            'title' => '自動チャージ',
            'description' => '残高が少なくなるとカードから自動で追加し、Xへの投稿が止まらないようにします。',
            'enabled' => '自動でチャージ',
            'threshold' => '残高がこの金額を下回ったら',
            'amount' => '追加する金額',
            'monthly_limit' => '月間上限',
            'monthly_limit_help' => '上限なしにする場合は空欄のまま。',
            'save' => '保存',
            'rule' => '残高が:thresholdを下回ると、カードから:amountが追加されます。',
            'rule_limit' => '月:limitまで。',
            'failed' => '前回の自動チャージが完了しなかったため、自動チャージはオフになりました。オンに戻すには、カードを確認するか別のカードで残高を追加してから、この設定をもう一度保存してください。',
        ],
        'ledger' => [
            'title' => '利用履歴',
            'columns' => [
                'date' => '日付',
                'description' => '内容',
                'amount' => '金額',
                'balance' => '残高',
            ],
            'empty_title' => 'まだ利用履歴はありません',
            'empty_description' => '追加した残高とXでの利用額がここに表示されます。',
            'quantity' => ':description × :count',
        ],
        'types' => [
            'top_up' => '残高を追加',
            'auto_top_up' => '自動チャージ',
            'charge' => '請求',
            'refund' => '返金',
            'refund_of' => '返金: :operation',
            'adjustment' => '調整',
            'card_refund' => 'カードへの返金',
            'refund_canceled' => '返金の取り消し',
            'chargeback' => 'チャージバック',
        ],
        'operations' => [
            'x_post_create' => 'Xへの投稿',
            'x_post_create_with_url' => 'Xへのリンク付き投稿',
            'x_post_read' => 'Xの投稿Insights',
            'x_user_read' => 'XのプロフィールInsights',
            'x_media_metadata_create' => 'Xの代替テキスト',
        ],
    ],
];
