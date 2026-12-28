---
paths:
  - app/Http/Controllers/App/InboxConversationController.php
---

# Controllers App

## The inbox has one page; Mentions and review-only channels show cards
There is no List view (owner decision 2026-12-28): app.inbox.index (and app.channels.inbox) renders By post, and renders the cards (BuildInboxPageProps::forList, view `list`) on the Mentions tab and when every channel in scope reads reviews but no comments (RendersInboxConversations::listsMessages()), on the same URL with no redirect, so every entry point (sidebar, direct URL, filter) shows them. Inbox scope checks live only in ChannelPermissions::inboxScopes() (`permissions.inbox_*` in config, Mastodon: read:notifications or read).
