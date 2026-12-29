---
paths:
  - app/Http/Controllers/App/InboxConversationController.php
---

# Controllers App

## Mentions and review-only channels in By post redirect to List
GET app.inbox.index (and app.channels.inbox) on the Mentions tab, or with channels whose drivers all read reviews but no comments (RendersInboxConversations::opensList()), redirects server-side to app.inbox.list.index (app.channels.inbox.list) with the same query, so every entry point (header link, direct URL, filter) lands in List view. List view on the Messages tab redirects back to app.inbox.index. ScopesInboxToChannel::inboxRedirect() takes the InboxView and keeps a channel page under its channel. Inbox scope checks live only in ChannelPermissions::inboxScopes() (`permissions.inbox_*` in config, Mastodon: read:notifications or read).
