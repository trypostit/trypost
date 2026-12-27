<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Sent by the :brand team',
        'manage_notifications' => 'Manage notifications',
        'signoff' => 'Best regards,',
        'team' => 'The TryPost Team',
    ],

    'account_disconnected' => [
        'subject' => 'Your :platform account in :workspace needs to be reconnected',
        'title' => 'Your :platform account needs to be reconnected',
        'preview' => 'Please reconnect your :platform account in :workspace to continue scheduling posts.',
        'heading' => 'Account Disconnected',
        'intro' => 'The following account was disconnected from the :workspace workspace.',
        'reasons_title' => 'This may have happened because:',
        'reason_expired' => 'Your access token expired',
        'reason_revoked' => 'You revoked access to TryPost',
        'reason_error' => 'There was an authentication error',
        'reconnect_cta' => 'Please reconnect your account to continue scheduling and publishing posts.',
        'button' => 'Reconnect Account',
    ],

    'email_verification' => [
        'subject' => 'Verify your email address',
        'preview' => 'Please verify your email address.',
        'greeting' => 'Hi :name,',
        'body' => 'Please confirm your email address by clicking the button below:',
        'button' => 'Verify Email Address',
        'ignore' => 'If you did not create an account, you can safely ignore this email.',
    ],

    'inbox_activity' => [
        'subject' => '{1} :count person commented on your :network post|[0,*] :count people commented on your :network post',
        'title' => 'New comments on your post',
        'heading' => '{1} :count person commented on your post|[0,*] :count people commented on your post',
        'subtitle' => "Reply while it's fresh to keep the conversation going.",
        'published_at' => 'Published :time (:timezone)',
        'post_without_text' => 'Post without text',
        'button' => 'View comments',
        'review_subject_rated' => 'New :stars review on :channel',
        'review_subject' => 'New review on :channel',
        'review_title' => 'New review',
        'review_heading_rated' => 'New review :stars',
        'review_heading' => 'New review',
        'review_subtitle' => 'Thank the reviewer or answer them while the review is fresh.',
        'reviewed_at' => 'Reviewed :time (:timezone)',
        'review_without_text' => 'Rating without a written review',
        'review_button' => 'View review',
    ],

    'password_reset' => [
        'subject' => 'Reset your password',
        'preview' => 'Reset your password.',
        'greeting' => 'Hi :name,',
        'body' => 'We received a request to reset your password. Click the button below to create a new password:',
        'button' => 'Reset Password',
        'expiry' => 'This link expires in 60 minutes. If you did not request a password reset, you can safely ignore this email.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count post is at risk in :workspace|[0,*] :count posts are at risk in :workspace',
        'title' => 'Posts May Fail to Publish',
        'heading' => 'Posts May Fail to Publish',
        'intro' => 'The following social accounts in your :workspace workspace need to be reconnected before these scheduled posts can publish:',
        'posts_label' => '{1} :count post scheduled: :times (:timezone)|[0,*] :count posts scheduled: :times (:timezone)',
        'reconnect_cta' => 'Please reconnect these accounts now to avoid missing your scheduled posts.',
        'button' => 'Reconnect Accounts',
    ],

    'post_note_added' => [
        'subject' => ':author added a note to a post',
        'title' => 'New note from :author',
        'heading' => 'New note on a post',
        'body' => ':author added a note to a post in the :workspace workspace.',
        'post_title' => 'Post',
        'post_without_text' => 'This post has no text yet.',
        'button' => 'View note',
        'mention_everyone' => 'all',
        'mention_unknown' => 'unknown',
    ],
    'post_note_mentioned' => [
        'subject' => ':author mentioned you in a note',
        'title' => ':author mentioned you',
        'heading' => 'You were mentioned in a note',
        'body' => ':author mentioned you in a note on a post in the :workspace workspace.',
        'post_title' => 'Post',
        'post_without_text' => 'This post has no text yet.',
        'button' => 'View note',
        'mention_everyone' => 'all',
        'mention_unknown' => 'unknown',
    ],
    'post_approval_requested' => [
        'subject' => ':name asked you to approve a post',
        'title' => 'A post needs your approval',
        'preview' => ':name asked for approval in :workspace.',
        'heading' => 'A post needs your approval',
        'body' => ':name (:email) asked for approval in the :workspace workspace.',
        'channel' => 'Channel',
        'requested_time' => 'Requested time',
        'next_queue_slot' => 'Next queue slot',
        'as_soon_as_approved' => 'As soon as it\'s approved',
        'post_without_text' => 'This post has no text yet.',
        'button' => 'View posts awaiting approval',
    ],

    'post_approved' => [
        'subject' => ':name approved your post',
        'title' => 'Your post was approved',
        'preview' => ':name approved your post in :workspace.',
        'heading' => 'Your post was approved',
        'body' => ':name approved your post in the :workspace workspace.',
        'channel' => 'Channel',
        'goes_out' => 'It will go out',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Publishing now',
        'button' => 'View in queue',
    ],

    'post_rejected' => [
        'subject' => ':name did not approve your post',
        'title' => 'Your post was not approved',
        'preview' => ':name moved your post back to drafts.',
        'heading' => 'Your post was not approved',
        'body' => ':name moved your post in the :workspace workspace back to drafts.',
        'channel' => 'Channel',
        'button' => 'View in drafts',
    ],

    'post_preview' => [
        'no_text' => 'Post without text',
        'error' => 'What went wrong',
    ],

    'post_publish_failed' => [
        'subject' => 'Your post failed to publish in :workspace',
        'title' => 'Your post failed to publish',
        'preview' => 'Your post failed to publish',
        'heading' => 'Your post failed to publish',
        'body' => 'We could not publish your post in :workspace.',
        'button' => 'View Post',
    ],

    'post_published' => [
        'subject' => 'Your post was published in :workspace',
        'title' => 'Your post was published',
        'preview' => 'Your post has been published successfully.',
        'heading' => 'Your post was published',
        'body' => 'Your post in the :workspace workspace has been published successfully.',
        'button' => 'View on social network',
        'open_in_app' => 'Open in TryPost',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook paused: :endpoint',
        'title' => 'Webhook paused after repeated failures',
        'preview' => 'We paused a webhook after 5 consecutive delivery failures.',
        'heading' => 'Webhook paused after repeated failures',
        'body' => 'We paused a webhook after 5 consecutive delivery failures.',
        'next_steps' => 'Review the endpoint and re-enable it from the webhook details page.',
        'button' => 'View webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count account needs to be reconnected in :workspace|[0,*] :count accounts need to be reconnected in :workspace',
        'title' => 'Accounts need reconnection',
        'heading' => 'Accounts need reconnection',
        'intro' => 'The following social accounts in your <strong>:workspace</strong> workspace have been disconnected and need to be reconnected:',
        'reasons_title' => 'This may have happened because:',
        'reason_expired' => 'Access tokens expired',
        'reason_revoked' => 'You revoked access to TryPost on the platform',
        'reason_changed' => 'The platform changed their authentication requirements',
        'reconnect_cta' => 'Please reconnect these accounts to continue scheduling and publishing posts.',
        'button' => 'Reconnect accounts',
    ],

    'workspace_invite' => [
        'subject' => 'You\'ve been invited to join :workspace',
        'title' => 'You\'ve been invited to join :workspace',
        'preview' => 'You\'ve been invited to join :workspace',
        'heading' => 'You\'ve been invited!',
        'intro' => 'You\'ve been invited to collaborate on the <strong>:workspace</strong> workspace.',
        'role' => 'You\'ve been invited as <strong>:role</strong>.',
        'roles' => ['admin' => 'Admin', 'member' => 'Member', 'needs_approval' => 'Member (posts need approval)'],
        'button' => 'Accept Invite',
        'expiry' => 'This invite expires in 7 days.',
    ],

    'wallet_topped_up' => [
        'subject' => 'We added :amount to your balance',
        'title' => 'Funds added',
        'heading' => 'Funds added',
        'intro' => 'We added :amount to your balance. Your balance is now :balance.',
        'usage' => 'Your posts and insights on X are paid from this balance. Every charge shows in your balance history.',
        'button' => 'View balance',
    ],

    'wallet_auto_topped_up' => [
        'subject' => 'We added :amount to your balance automatically',
        'title' => 'Balance topped up automatically',
        'heading' => 'Balance topped up automatically',
        'intro' => 'Your balance was running low, so we charged your card :card and added :amount. Your balance is now :balance.',
        'month_total_with_limit' => 'Automatic top-ups this month: :total of :limit.',
        'month_total' => 'Automatic top-ups this month: :total.',
        'manage' => 'You can change or turn off auto top-up whenever you want.',
        'button' => 'Change auto top-up',
    ],

    'wallet_auto_top_up_failed' => [
        'subject' => 'Auto top-up failed: add funds to your balance',
        'title' => 'Auto top-up failed',
        'heading' => 'Auto top-up failed',
        'intro' => 'We couldn\'t charge your card to top up your balance, so auto top-up is now off.',
        'balance' => 'Your balance is :balance. When it runs out, your posts and insights on X stop.',
        'cta' => 'Add funds to keep them running, then turn auto top-up back on.',
        'button' => 'Add funds',
    ],

    'wallet_auto_top_up_limit_reached' => [
        'subject' => 'Auto top-up paused: monthly limit reached',
        'title' => 'Monthly auto top-up limit reached',
        'heading' => 'Monthly auto top-up limit reached',
        'intro' => 'Automatic top-ups this month add up to :total of your :limit limit, so the next :amount top-up would go over it. We won\'t charge your card again until next month.',
        'balance' => 'Your balance is :balance. When it runs out, your posts and insights on X stop.',
        'cta' => 'Add funds now, or raise the monthly limit in your billing settings.',
        'button' => 'Add funds',
    ],

    'wallet_low_balance' => [
        'subject' => 'Your balance is low: :balance',
        'title' => 'Low balance',
        'heading' => 'Low balance',
        'intro' => 'Your balance is :balance. Your posts and insights on X are paid from it.',
        'cta' => 'Add funds before it runs out so your posts and insights on X keep going.',
        'button' => 'Add funds',
    ],

    'wallet_posts_at_risk' => [
        'subject' => '{1} :count scheduled X post may not publish|[0,*] :count scheduled X posts may not publish',
        'title' => 'Scheduled X posts may not publish',
        'heading' => 'Scheduled X posts may not publish',
        'intro' => 'Publishing the X posts you scheduled in the next 24 hours costs :cost, and your balance is :balance.',
        'posts_label' => '{1} :count post scheduled: :times (:timezone)|[0,*] :count posts scheduled: :times (:timezone)',
        'cta' => 'Add funds so they publish on time.',
        'button' => 'Add funds',
    ],

    'wallet_posts_blocked' => [
        'subject' => '{1} :count X post wasn\'t published: not enough funds|[0,*] :count X posts weren\'t published: not enough funds',
        'title' => 'X posts not published',
        'heading' => 'X posts not published',
        'intro' => '{1} Your balance is :balance and publishing this X post costs :cost, so it wasn\'t published.|[0,*] Your balance is :balance and publishing these X posts costs :cost, so they weren\'t published.',
        'cta' => 'Add funds, then open each post and choose Retry.',
        'button' => 'Add funds',
    ],

];
