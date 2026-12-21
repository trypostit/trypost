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
            'channels' => ['monthly' => '$19'],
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
        'channels_tagline' => 'つないだアカウントの分だけお支払い。',
        'socials_tagline' => 'クリエイターや小規模ブランド向け。',
        'workspaces_tagline' => '代理店や大規模ビジネス向け。',
        'everything_included' => 'すべて含まれます',
        'features' => [
            'networks_all' => 'すべてのSNSに対応',
            'networks_all_tooltip' => 'すべてに1か所から投稿できます。',
            'channels_included' => 'SNSアカウント:count件込み',
            'channels_included_tooltip' => 'さらに必要ですか？追加のアカウントごとに月額料金に加算され、確定前に新しい料金を確認できます。',
            'channels_capped' => 'SNSアカウント:count件まで',
            'channels_capped_tooltip' => '現在のプランは:count件までです。さらに接続するには、アカウントごとに課金されるプランに切り替えます。',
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
        'payments' => 'お支払い',
        'balance' => '残高',
    ],

    'payments' => [
        'columns' => [
            'date' => '日付',
            'type' => '種類',
            'amount' => '金額',
            'status' => 'ステータス',
        ],
        'kinds' => [
            'subscription' => 'サブスクリプション',
            'wallet' => '残高のチャージ',
        ],
        'empty_title' => 'お支払いはまだありません',
        'empty_description' => '初回のお支払い後、ここに表示されます。',
        'paid' => '支払い済み',
        'view' => '請求書を表示',
        'invoice_unavailable' => 'この請求書を開けませんでした。もう一度お試しください。',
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
        'subscription_required' => 'プランにまだ申し込んでいません。残高を追加するには、先に申し込んでください。',
        'subscribe' => '今すぐ申し込む',
        'checkout_item' => 'TryPost残高：:amount米ドル',
        'balance' => [
            'title' => '現在の残高',
            'description' => 'Xでの投稿とInsightsの料金に充てられます。',
        ],
        'add_funds' => [
            'button' => '残高を追加',
            'description' => ':minから:maxまでの金額を選んでください。',
            'custom' => 'その他の金額',
            'submit' => ':amountを追加',
            'rate_unavailable' => 'お使いの通貨での価格を読み込めませんでした。もう一度お試しください。',
        ],
        'validation' => [
            'amount' => ':minから:maxまでの金額を選んでください。',
            'threshold_required' => 'チャージする残高を入力してください。',
            'threshold' => ':minから:maxまでの残高を入力してください。',
            'monthly_limit' => '月間上限は:max以下で入力してください。',
            'monthly_limit_below_amount' => '月間上限は追加する金額以上にしてください。',
        ],
        'auto_top_up' => [
            'needs_card' => 'カードがまだ保存されていません。自動チャージをオンにするには、一度カードで残高を追加してください。',
            'title' => '自動チャージ',
            'description' => '残高が少なくなるとカードに請求し、Xへの投稿が止まらないようにします。',
            'enabled' => '自動でチャージ',
            'threshold' => '残高がこの金額を下回ったら',
            'amount' => '追加する金額',
            'monthly_limit' => '月間上限',
            'monthly_limit_help' => '上限なしにする場合は空欄のまま。',
            'save' => '保存',
            'off' => '自動チャージはオフです。',
            'rule' => '残高が:thresholdを下回ると、カードから:amountを追加します。',
            'rule_limit' => '月:limitまで。',
            'failed' => '前回の自動チャージが完了しなかったため、オフにしました。カードを確認するか別のカードで残高を追加してから保存すると、オンに戻ります。',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'プランにチャンネルを追加',
            'move_title' => 'チャンネルごとの料金プランに切り替え',
            'add_description' => '現在のプランには:included件のチャンネルが含まれます。これを追加すると:count件になり、月額:monthlyです。',
            'move_description' => '現在のプランは:included件までです。さらに接続するには、チャンネルごとの料金プランに切り替えます：:count件で月額:monthly。',
            'due_now' => '今回の請求期間の残り分として、本日:amountをお支払いいただきます。',
            'load_failed' => '新しい料金を読み込めませんでした。もう一度お試しください。',
            'retry' => '再試行',
            'add_confirm' => '追加して支払う',
            'move_confirm' => 'プランを変更',
        ],
        'errors' => [
            'charge_refused' => 'カードが拒否されたため、チャンネルは接続されませんでした。請求ページでカードを更新して、もう一度お試しください。',
            'owner_must_add' => 'プランに空きがないため、チャンネルを追加できません。さらに接続するには、:ownerが接続する必要があります。',
            'past_due' => '前回のお支払いに失敗したため、まだチャンネルを追加できません。請求ページでカードを更新して、もう一度お試しください。',
            'subscribe' => 'チャンネルを接続するには、まずプランに登録してください。',
        ],
    ],
];
