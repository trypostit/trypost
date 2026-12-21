<?php

declare(strict_types=1);

return [
    'title' => 'Billing',

    'past_due_notice' => [
        'title' => 'Payment past due',
        'description' => 'Update your payment method to keep your subscription active.',
        'cta' => 'Update payment',
    ],

    'subscribe' => [
        'billed_monthly' => 'Billed monthly',
        'prices' => [
            'channels' => ['monthly' => '$19'],
            'socials' => ['monthly' => '$19', 'yearly_per_month' => '$15.83', 'yearly' => '$190'],
            'workspaces' => ['monthly' => '$99', 'yearly_per_month' => '$82.50', 'yearly' => '$990'],
        ],
    ],

    'plans' => [
        'description' => 'Upgrade or downgrade at any time.',
        'monthly' => 'Monthly',
        'yearly' => 'Yearly',
        'save_two_months' => '2 months free',
        'per_month' => '/month',
        'per_year' => '/year',
        'workspaces_one' => 'One workspace',
        'workspaces_unlimited' => 'Unlimited workspaces',
        'workspaces_tooltip' => 'A workspace is one brand or client, kept separate from the rest: its own social accounts, signatures, labels, analytics, member permissions, and MCP connection.',
        'current' => 'Current plan',
        'switch_to_yearly' => 'Switch to yearly',
        'switch_to_monthly' => 'Switch to monthly',
        'select' => 'Choose :plan',
        'upgrade' => 'Upgrade to :plan',
        'downgrade' => 'Downgrade to :plan',
        'billed_yearly_total' => 'Billed annually · :price (2 months free)',
        'channels_tagline' => 'Pay only for the accounts you connect.',
        'socials_tagline' => 'Best for creators and small brands.',
        'workspaces_tagline' => 'Best for agencies and larger businesses.',
        'everything_included' => 'Everything included',
        'features' => [
            'networks_all' => 'All social networks included',
            'networks_all_tooltip' => 'Post to all of them from one place.',
            'channels_included' => ':count social accounts included',
            'channels_included_tooltip' => 'Need more? Each extra account is added to your monthly price, and you see the new price before you confirm.',
            'channels_capped' => 'Up to :count social accounts',
            'channels_capped_tooltip' => 'Your plan covers up to :count accounts. To connect more, you move to the plan that charges per account.',
            'calendar' => 'Content calendar',
            'ideas' => 'Content planning',
            'ideas_tooltip' => 'Jot down your ideas, keep them organized in one place and turn the best ones into content whenever you want.',
            'calendar_tooltip' => 'See every scheduled and published post in one place, by month or by week.',
            'ai' => 'AI writing assistant',
            'ai_tooltip' => 'Write, rewrite and adjust the tone of your posts with AI, in your language.',
            'mcp' => 'Run TryPost from Claude or ChatGPT',
            'mcp_tooltip' => 'Connect Claude, ChatGPT or another AI. Ask it to create and schedule posts, fill your queue, organize ideas and show how you\'re growing.',
            'repurpose' => 'Automatic video reposting',
            'repurpose_tooltip' => 'Posted a video on Instagram? TryPost automatically reposts it to TikTok, YouTube, Facebook and your other networks.',
            'analytics' => 'Advanced analytics',
            'analytics_tooltip' => 'See all your networks together, like your total followers, or filter by network and by post. Views, reach, likes, comments and more, so you know what works.',
            'team' => 'Unlimited team members',
            'team_tooltip' => 'Invite as many people as you want to your team, at no extra cost. Set what each person can do and approve posts before they go out.',
        ],
    ],

    'current_plan' => [
        'statuses' => [
            'active' => 'Active',
            'trial' => 'Free trial',
            'cancelling' => 'Cancelled',
            'past_due' => 'Past due',
        ],
        'change' => 'Change plan',
        'subscribe' => 'Subscribe now',
        'trial_until' => 'Trial until :date',
        'cancelled' => 'Cancelled, ends on :date',
        'discount_until' => ':discount off until :date',
        'discount_forever' => ':discount off on every payment',
        'discount_once' => ':discount off your next payment',
    ],

    'subscription' => [
        'title' => 'Payment methods',
        'default' => 'Default',
        'description' => 'Update your card or billing details on Stripe.',
        'no_payment_method' => 'No payment method on file yet.',
        'expires_on' => 'Expires :date',
        'manage_stripe' => 'Manage on Stripe',
    ],

    'tabs' => [
        'plan' => 'Plan',
        'payments' => 'Payments',
        'balance' => 'Balance',
    ],

    'payments' => [
        'columns' => [
            'date' => 'Date',
            'type' => 'Type',
            'amount' => 'Amount',
            'status' => 'Status',
        ],
        'kinds' => [
            'subscription' => 'Subscription',
            'wallet' => 'Balance top-up',
        ],
        'empty_title' => 'No payments yet',
        'empty_description' => 'Your payments show up here after the first one.',
        'paid' => 'Paid',
        'view' => 'View invoice',
        'invoice_unavailable' => 'Couldn\'t open this invoice. Try again.',
    ],

    'flash' => [
        'plan_changed' => 'You are now on the :plan plan.',
        'cannot_manage' => 'Only the account owner can manage billing.',
        'too_many_workspaces' => 'You have :count workspaces. This plan includes :limit — delete the extras before switching.',
        'subscription_required' => 'An active subscription is required to use AI features.',
    ],

    'processing' => [
        'page_title' => 'Processing...',
        'title' => 'Processing your subscription',
        'description' => 'Please wait while we set up your account. This will only take a moment.',
    ],
    'wallet' => [
        'subscription_required' => 'You don\'t have a plan yet. To add funds, subscribe first.',
        'subscribe' => 'Subscribe now',
        'checkout_item' => 'TryPost balance: US$ :amount',
        'balance' => [
            'title' => 'Current balance',
            'description' => 'Pays for your posts and insights on X.',
        ],
        'add_funds' => [
            'button' => 'Add funds',
            'description' => 'Choose an amount from :min to :max.',
            'custom' => 'Other amount',
            'submit' => 'Add :amount',
            'rate_unavailable' => 'Couldn\'t load the price in your currency. Try again.',
        ],
        'validation' => [
            'amount' => 'Choose an amount from :min to :max.',
            'threshold_required' => 'Enter the balance to top up at.',
            'threshold' => 'Enter a balance from :min to :max.',
            'monthly_limit' => 'Enter a monthly limit of up to :max.',
            'monthly_limit_below_amount' => 'Set a monthly limit at least as high as the amount you add.',
        ],
        'auto_top_up' => [
            'needs_card' => 'You haven\'t saved a card yet. To turn on auto top-up, add funds once with your card.',
            'title' => 'Auto top-up',
            'description' => 'We charge your card when your balance runs low, so your posts on X keep going out.',
            'enabled' => 'Top up automatically',
            'threshold' => 'When balance is below',
            'amount' => 'Add',
            'monthly_limit' => 'Monthly limit',
            'monthly_limit_help' => 'Leave empty for no limit.',
            'save' => 'Save',
            'off' => 'Auto top-up is off.',
            'rule' => 'When your balance falls below :threshold, we add :amount from your card.',
            'rule_limit' => 'Up to :limit a month.',
            'failed' => 'Your last auto top-up didn\'t go through, so we turned it off. Check your card or add funds with another one, then save to turn it back on.',
        ],
    ],
    'channels' => [
        'dialog' => [
            'add_title' => 'Add a channel to your plan',
            'move_title' => 'Move to the plan billed per channel',
            'add_description' => 'Your plan includes :included channels. With this one you\'ll have :count, for :monthly a month.',
            'move_description' => 'Your plan covers up to :included channels. To connect more, you move to the plan billed per channel: :count channels for :monthly a month.',
            'due_now' => 'You pay :amount today for the rest of this billing period.',
            'load_failed' => 'Couldn\'t load the new price. Try again.',
            'retry' => 'Try again',
            'add_confirm' => 'Add and pay',
            'move_confirm' => 'Move plan',
        ],
        'errors' => [
            'charge_refused' => 'Your card was declined, so the channel wasn\'t connected. Update your card in Billing and try again.',
            'owner_must_add' => 'Your plan has no room for another channel. To connect more, :owner needs to connect it.',
            'past_due' => 'Your last payment failed, so you can\'t add channels yet. Update your card in Billing and try again.',
            'subscribe' => 'To connect channels, subscribe to a plan first.',
        ],
    ],
];
