<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => '由 :brand 团队发送',
        'manage_notifications' => '管理通知',
        'signoff' => '祝好，',
        'team' => 'TryPost 团队',
    ],

    'account_disconnected' => [
        'subject' => ':workspace 中的 :platform 账号需要重新连接',
        'title' => ':platform 账号需要重新连接',
        'preview' => '请重新连接 :workspace 中的 :platform 账号，以继续排期发布。',
        'heading' => '账号已断开',
        'intro' => '以下账号已与工作区 :workspace 断开连接。',
        'reasons_title' => '可能的原因：',
        'reason_expired' => '访问令牌已过期',
        'reason_revoked' => '你撤销了 TryPost 的访问权限',
        'reason_error' => '出现了认证错误',
        'reconnect_cta' => '请重新连接账号，以继续排期和发布内容。',
        'button' => '重新连接账号',
    ],

    'email_verification' => [
        'subject' => '请验证你的邮箱地址',
        'preview' => '请验证你的邮箱地址。',
        'greeting' => ':name，你好：',
        'body' => '请点击下方按钮确认你的邮箱地址：',
        'button' => '验证邮箱',
        'ignore' => '如果你没有创建账号，可以忽略这封邮件。',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count 人评论了你在 :network 上的内容|[0,*] :count 人评论了你在 :network 上的内容',
        'title' => '你的内容有新评论',
        'heading' => '{1} :count 人评论了你的内容|[0,*] :count 人评论了你的内容',
        'subtitle' => '趁热回复，让对话继续下去。',
        'published_at' => '发布于 :time（:timezone）',
        'post_without_text' => '无文字内容',
        'button' => '查看评论',
        'review_subject_rated' => ':channel 收到新评价 :stars',
        'review_subject' => ':channel 收到新评价',
        'review_title' => '新评价',
        'review_heading_rated' => '新评价 :stars',
        'review_heading' => '新评价',
        'review_subtitle' => '趁评价还新，表示感谢或回复对方。',
        'reviewed_at' => '评价于 :time（:timezone）',
        'review_without_text' => '仅评分，无文字评价',
        'review_button' => '查看评价',
    ],

    'password_reset' => [
        'subject' => '重置你的密码',
        'preview' => '重置你的密码。',
        'greeting' => ':name，你好：',
        'body' => '我们收到了重置密码的请求。请点击下方按钮设置新密码：',
        'button' => '重置密码',
        'expiry' => '该链接 60 分钟后失效。如果不是你本人操作，可以忽略这封邮件。',
    ],

    'post_at_risk' => [
        'subject' => '{1} :workspace 中有 :count 条内容可能无法发布|[0,*] :workspace 中有 :count 条内容可能无法发布',
        'title' => '内容可能无法发布',
        'heading' => '内容可能无法发布',
        'intro' => '需要重新连接工作区 :workspace 中的以下账号，这些已排期的内容才能发布：',
        'posts_label' => '{1} 已排期 :count 条：:times (:timezone)|[0,*] 已排期 :count 条：:times (:timezone)',
        'reconnect_cta' => '请立即重新连接这些账号，以免错过已排期的发布。',
        'button' => '重新连接账号',
    ],

    'post_note_added' => [
        'subject' => ':author 为一篇帖子添加了备注',
        'title' => '来自 :author 的新备注',
        'heading' => '帖子有新备注',
        'body' => ':author 在工作区 :workspace 中为一篇帖子添加了备注。',
        'post_title' => '帖子',
        'post_without_text' => '这篇帖子还没有文字。',
        'button' => '查看备注',
        'mention_everyone' => '所有人',
        'mention_unknown' => '未知',
    ],
    'post_note_mentioned' => [
        'subject' => ':author 在备注中提到了你',
        'title' => ':author 提到了你',
        'heading' => '有人在备注中提到了你',
        'body' => ':author 在工作区 :workspace 的一篇帖子备注中提到了你。',
        'post_title' => '帖子',
        'post_without_text' => '这篇帖子还没有文字。',
        'button' => '查看备注',
        'mention_everyone' => '所有人',
        'mention_unknown' => '未知',
    ],
    'post_approval_requested' => [
        'subject' => ':name 请你审批一条帖子',
        'title' => '有帖子需要你的审批',
        'preview' => ':name 在 :workspace 中请求审批。',
        'heading' => '有帖子需要你的审批',
        'body' => ':name（:email）在工作区 :workspace 中请求审批。',
        'channel' => '频道',
        'requested_time' => '请求的时间',
        'next_queue_slot' => '队列中的下一个时段',
        'as_soon_as_approved' => '获批后立即发布',
        'post_without_text' => '该帖子还没有文字。',
        'button' => '查看待审批的帖子',
    ],

    'post_approved' => [
        'subject' => ':name 批准了你的帖子',
        'title' => '你的帖子已获批准',
        'preview' => ':name 在 :workspace 中批准了你的帖子。',
        'heading' => '你的帖子已获批准',
        'body' => ':name 在工作区 :workspace 中批准了你的帖子。',
        'channel' => '频道',
        'goes_out' => '发布时间',
        'channel_time' => ':channel：:time',
        'publishing_now' => '正在发布',
        'button' => '在队列中查看',
    ],

    'post_rejected' => [
        'subject' => ':name 未批准你的帖子',
        'title' => '你的帖子未获批准',
        'preview' => ':name 已将你的帖子退回草稿。',
        'heading' => '你的帖子未获批准',
        'body' => ':name 已将你在工作区 :workspace 中的帖子退回草稿。',
        'channel' => '频道',
        'button' => '在草稿中查看',
    ],

    'post_preview' => [
        'no_text' => '无文字的帖子',
        'error' => '错误详情',
    ],

    'post_publish_failed' => [
        'subject' => ':workspace 中的内容发布失败',
        'title' => '内容发布失败',
        'preview' => '内容发布失败',
        'heading' => '内容发布失败',
        'body' => '无法发布 :workspace 中的帖子。',
        'button' => '查看内容',
    ],

    'post_published' => [
        'subject' => ':workspace 中的内容已发布',
        'title' => '内容已发布',
        'preview' => '你的内容已成功发布。',
        'heading' => '内容已发布',
        'body' => '工作区 :workspace 中的内容已成功发布。',
        'button' => '在社交平台查看',
        'open_in_app' => '在 TryPost 中打开',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook 已暂停：:endpoint',
        'title' => 'Webhook 因连续失败已暂停',
        'preview' => '连续 5 次投递失败后，我们暂停了一个 webhook。',
        'heading' => 'Webhook 因连续失败已暂停',
        'body' => '连续 5 次投递失败后，我们暂停了一个 webhook。',
        'next_steps' => '请检查该 endpoint，并在 webhook 详情页重新启用。',
        'button' => '查看 webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :workspace 工作区中有 :count 个账号需要重新连接|[0,*] :workspace 工作区中有 :count 个账号需要重新连接',
        'title' => '账号需要重新连接',
        'heading' => '账号需要重新连接',
        'intro' => '你 <strong>:workspace</strong> 工作区中的以下社交账号已断开连接，需要重新连接：',
        'reasons_title' => '这可能是由于以下原因：',
        'reason_expired' => '访问令牌已过期',
        'reason_revoked' => '你在该平台上撤销了对 TryPost 的授权',
        'reason_changed' => '该平台更改了其身份验证要求',
        'reconnect_cta' => '请重新连接这些账号，以继续安排和发布帖子。',
        'button' => '重新连接账号',
    ],

    'workspace_invite' => [
        'subject' => '你被邀请加入 :workspace',
        'title' => '你被邀请加入 :workspace',
        'preview' => '你被邀请加入 :workspace',
        'heading' => '你收到一份邀请',
        'intro' => '你被邀请加入工作区 <strong>:workspace</strong> 一起协作。',
        'role' => '你被邀请的角色是 <strong>:role</strong>。',
        'roles' => ['admin' => '管理员', 'member' => '成员', 'needs_approval' => '成员（帖子需要审批）'],
        'button' => '接受邀请',
        'expiry' => '该邀请 7 天后失效。',
    ],

    'wallet_topped_up' => [
        'subject' => '我们已向你的余额添加 :amount',
        'title' => '余额已添加',
        'heading' => '余额已添加',
        'intro' => '我们已向你的余额添加 :amount。当前余额为 :balance。',
        'usage' => '你在 X 上的帖子和 Insights 费用从此余额中扣除。每笔扣款都会显示在余额记录中。',
        'button' => '查看余额',
    ],

    'wallet_auto_topped_up' => [
        'subject' => '我们已自动为你的余额充值 :amount',
        'title' => '余额已自动充值',
        'heading' => '余额已自动充值',
        'intro' => '你的余额偏低，因此我们从银行卡 :card 扣款并充值了 :amount。当前余额为 :balance。',
        'month_total_with_limit' => '本月自动充值：:total / :limit。',
        'month_total' => '本月自动充值：:total。',
        'manage' => '你可以随时更改或关闭自动充值。',
        'button' => '更改自动充值',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => '自动充值失败：请充值余额',
        'title' => '自动充值失败',
        'heading' => '自动充值失败',
        'intro' => '我们无法从你的银行卡扣款来为余额充值，因此已关闭自动充值。',
        'balance' => '当前余额为 :balance。余额用完后，你在 X 上的帖子和 Insights 将停止。',
        'cta' => '请充值以保持它们运行，然后重新开启自动充值。',
        'button' => '充值',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => '自动充值已暂停：已达到月度上限',
        'title' => '已达到月度自动充值上限',
        'heading' => '已达到月度自动充值上限',
        'intro' => '本月自动充值已达 :total（上限 :limit），下一次 :amount 的充值将超出上限。下个月前我们不会再从银行卡扣款。',
        'balance' => '当前余额为 :balance。余额用完后，你在 X 上的帖子和 Insights 将停止。',
        'cta' => '请现在充值，或在账单设置中提高月度上限。',
        'button' => '充值',
    ],

    'wallet_low_balance' => [
        'subject' => '余额偏低：:balance',
        'title' => '余额偏低',
        'heading' => '余额偏低',
        'intro' => '你的余额为 :balance。你在 X 上的帖子和 Insights 费用从中扣除。',
        'cta' => '请在余额用完前充值，让你在 X 上的帖子和 Insights 继续运行。',
        'button' => '充值',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count 条已排期的 X 帖子可能无法发布|[0,*] :count 条已排期的 X 帖子可能无法发布',
        'title' => '已排期的 X 帖子可能无法发布',
        'heading' => '已排期的 X 帖子可能无法发布',
        'intro' => '发布你在未来 24 小时内排期的 X 帖子需要 :cost，而你的余额为 :balance。',
        'posts_label' => '{1} 已排期 :count 条帖子：:times（:timezone）|[0,*] 已排期 :count 条帖子：:times（:timezone）',
        'cta' => '请充值，让它们按时发布。',
        'button' => '充值',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count 条 X 帖子未发布：余额不足|[0,*] :count 条 X 帖子未发布：余额不足',
        'title' => 'X 帖子未发布',
        'heading' => 'X 帖子未发布',
        'intro' => '{1} 你的余额为 :balance，发布这条 X 帖子需要 :cost，因此未能发布。|[0,*] 你的余额为 :balance，发布这些 X 帖子需要 :cost，因此未能发布。',
        'cta' => '请充值，然后打开每条帖子并选择“重试”。',
        'button' => '充值',
    ],

];
