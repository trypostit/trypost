### Added

- An Inbox for comments, mentions, Google reviews and direct messages from Instagram, Facebook,
  Threads, X, YouTube, Google Business, Bluesky and Mastodon. Reply, like, hide or resolve each one
  without leaving TryPost, and filter by channel, network, post or date.
- X in the Inbox: replies to your posts, mentions and one-to-one direct messages, which you can
  answer (likes and hiding are not available on X). Reconnect an X channel to get its direct
  messages. On TryPost Cloud, the account owner turns the Inbox on for each X channel, and what it
  reads and sends is paid from your X balance at X's prices.
- Saved replies: write an answer once and reuse it from any reply box in the Inbox.
- An email with new activity on your posts, which you can turn off in your notification settings.
- **Self-hosted: run php artisan migrate after you upgrade, and turn on each network's Inbox tabs
  with the INBOX_<NETWORK>_COMMENTS_ENABLED, _MENTIONS_ENABLED and _MESSAGES_ENABLED variables
  (for X: INBOX_X_COMMENTS_ENABLED, INBOX_X_MENTIONS_ENABLED and INBOX_X_MESSAGES_ENABLED, with
  INBOX_X_POLL_MINUTES and INBOX_X_MESSAGES_POLL_MINUTES to change how often X is read).**
