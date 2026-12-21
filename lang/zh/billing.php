<?php

declare(strict_types=1);

return [
    'title' => '账单',

    'past_due_notice' => [
        'title' => '付款已逾期',
        'description' => '请更新你的付款方式以保持订阅有效。',
        'cta' => '更新付款方式',
    ],

    'subscribe' => [
        'billed_monthly' => '按月计费',
        'prices' => [
            'channels' => ['monthly' => '$19'],
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => '随时可以升级或降级。',
        'monthly' => '按月',
        'yearly' => '按年',
        'save_two_months' => '免两个月',
        'per_month' => '/月',
        'per_year' => '/年',
        'workspaces_one' => '一个工作区',
        'workspaces_unlimited' => '无限工作区',
        'workspaces_tooltip' => '一个工作区对应一个品牌或客户，与其他工作区相互隔离：拥有自己的社交账号、签名、标签、数据分析、成员权限和 MCP 连接。',
        'current' => '当前套餐',
        'switch_to_yearly' => '切换到年付',
        'switch_to_monthly' => '切换到月付',
        'select' => '选择 :plan',
        'upgrade' => '升级到 :plan',
        'downgrade' => '降级到 :plan',
        'billed_yearly_total' => '按年计费 · :price（免两个月）',
        'channels_tagline' => '只为你连接的账号付费。',
        'socials_tagline' => '适合创作者和小品牌。',
        'workspaces_tagline' => '适合代理商和大型业务。',
        'everything_included' => '全部包含',
        'features' => [
            'networks_all' => '包含所有社交平台',
            'networks_all_tooltip' => '在一个地方发布到所有平台。',
            'channels_included' => '包含 :count 个社交账号',
            'channels_included_tooltip' => '需要更多？每个额外账号都会计入月费，确认前你会看到新的价格。',
            'channels_capped' => '最多 :count 个社交账号',
            'channels_capped_tooltip' => '你的套餐最多包含 :count 个账号。要连接更多，需要切换到按账号计费的套餐。',
            'calendar' => '内容日历',
            'ideas' => '内容规划',
            'ideas_tooltip' => '随手记下点子，集中整理，好点子随时变成内容。',
            'calendar_tooltip' => '在一个地方按月或按周查看所有已排期和已发布的帖子。',
            'ai' => 'AI 写作助手',
            'ai_tooltip' => '用 AI 撰写、改写帖子并调整语气，支持你的语言。',
            'mcp' => '在 Claude 或 ChatGPT 中使用 TryPost',
            'mcp_tooltip' => '连接 Claude、ChatGPT 或其他 AI。让它创建和排期帖子、填充队列、整理点子，并展示你的增长。',
            'repurpose' => '视频自动转发',
            'repurpose_tooltip' => '在 Instagram 发了视频？TryPost 会自动把它转发到 TikTok、YouTube、Facebook 和你的其他平台。',
            'analytics' => '高级数据分析',
            'analytics_tooltip' => '把所有平台合起来看，比如粉丝总数，也可以按平台和帖子筛选。观看、覆盖、点赞、评论等数据，帮你知道什么最有效。',
            'team' => '不限团队成员',
            'team_tooltip' => '想邀请多少人加入团队都可以，不收额外费用。设定每个人能做什么，发布前先审批。',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => '生效中',
            'trial' => '免费试用',
            'cancelling' => '已取消',
            'past_due' => '已逾期',
        ],
        'change' => '更改套餐',
        'subscribe' => '立即订阅',
        'trial_until' => '试用至 :date',
        'cancelled' => '已取消，将于 :date 结束',
        'discount_until' => '优惠 :discount，截至 :date',
        'discount_forever' => '每次付款优惠 :discount',
        'discount_once' => '下次付款优惠 :discount',
    ],

    'subscription' => [
        'title' => '付款方式',
        'default' => '默认',
        'description' => '在 Stripe 更新你的卡片或账单信息。',
        'no_payment_method' => '尚未添加付款方式。',
        'expires_on' => '有效期至 :date',
        'manage_stripe' => '在 Stripe 上管理',
    ],

    'tabs' => [
        'plan' => '套餐',
        'payments' => '付款',
        'balance' => '余额',
    ],

    'payments' => [
        'columns' => [
            'date' => '日期',
            'type' => '类型',
            'amount' => '金额',
            'status' => '状态',
        ],
        'kinds' => [
            'subscription' => '订阅',
            'wallet' => '余额充值',
        ],
        'empty_title' => '暂无付款',
        'empty_description' => '首次付款后，你的付款记录会显示在这里。',
        'paid' => '已支付',
        'view' => '查看发票',
        'invoice_unavailable' => '无法打开此发票。请重试。',
    ],

    'flash' => [
        'plan_changed' => '你现在使用的是 :plan 套餐。',
        'cannot_manage' => '只有账户所有者才能管理账单。',
        'too_many_workspaces' => '你有 :count 个工作区。此套餐包含 :limit 个 — 切换前请先删除多余的。',
        'subscription_required' => '使用 AI 功能需要有效的订阅。',
    ],

    'processing' => [
        'page_title' => '处理中…',
        'title' => '正在处理你的订阅',
        'description' => '正在为你设置账户，请稍候。这只需片刻。',
    ],
    'wallet' => [
        'subscription_required' => '你还没有套餐。要充值，请先订阅。',
        'subscribe' => '立即订阅',
        'checkout_item' => 'TryPost 余额：:amount 美元',
        'balance' => [
            'title' => '当前余额',
            'description' => '用于支付你在 X 上的帖子和 Insights 费用。',
        ],
        'add_funds' => [
            'button' => '充值',
            'description' => '选择 :min 到 :max 之间的金额。',
            'custom' => '其他金额',
            'submit' => '充值 :amount',
            'rate_unavailable' => '无法加载以您的货币计价的价格。请重试。',
        ],
        'validation' => [
            'amount' => '选择 :min 到 :max 之间的金额。',
            'threshold_required' => '输入触发充值的余额。',
            'threshold' => '输入 :min 到 :max 之间的余额。',
            'monthly_limit' => '输入不超过 :max 的每月上限。',
            'monthly_limit_below_amount' => '每月上限不能低于充值金额。',
        ],
        'auto_top_up' => [
            'needs_card' => '你还没有保存银行卡。要开启自动充值，请先用你的银行卡充值一次。',
            'title' => '自动充值',
            'description' => '余额不足时，我们会从你的银行卡扣款，让你在 X 上的帖子持续发布。',
            'enabled' => '自动充值',
            'threshold' => '当余额低于',
            'amount' => '充值金额',
            'monthly_limit' => '每月上限',
            'monthly_limit_help' => '留空表示不设上限。',
            'save' => '保存',
            'off' => '自动充值已关闭。',
            'rule' => '当余额低于 :threshold 时，我们会从你的银行卡充值 :amount。',
            'rule_limit' => '每月最多 :limit。',
            'failed' => '上一次自动充值未成功，已为你关闭。检查你的银行卡或用其他银行卡充值，然后保存即可重新开启。',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => '为套餐添加频道',
            'move_title' => '切换到按频道计费的套餐',
            'add_description' => '你的套餐包含 :included 个频道。加上这个后你将有 :count 个，每月 :monthly。',
            'move_description' => '你的套餐最多包含 :included 个频道。要连接更多，需要切换到按频道计费的套餐：:count 个频道，每月 :monthly。',
            'due_now' => '你今天需支付 :amount，用于本计费周期的剩余时间。',
            'load_failed' => '无法加载新价格。请重试。',
            'retry' => '重试',
            'add_confirm' => '添加并付款',
            'move_confirm' => '更换套餐',
        ],
        'errors' => [
            'charge_refused' => '你的卡被拒绝，因此频道未连接。请在账单页面更新卡片后重试。',
            'owner_must_add' => '你的套餐已没有空间添加频道。要连接更多，需要由 :owner 来连接。',
            'past_due' => '你的上一次付款失败，因此暂时无法添加频道。请在账单页面更新卡片后重试。',
            'subscribe' => '要连接频道，请先订阅一个套餐。',
        ],
    ],
];
