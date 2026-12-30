---
paths:
  - 'resources/js/lib/app/inbox/**'
---

# Lib

## Inertia v3 sends reset keys as partial data
Inertia v3 adds every `reset` key to X-Inertia-Partial-Data, so a router visit with `reset` becomes a partial reload of only those props. A filter visit in the inbox therefore passes `only: INBOX_PAGE_KEYS` (every page prop) together with `reset: INBOX_SCROLL_KEYS`; without it the filters, view and counts keep their old values (tests/Browser/App/InboxTest.php "picking a status updates the filter").

## Inbox reloads name the open conversation
On the index route the server picks a default post/conversation by sort, which moves after an action. So every action and realtime reload leaves conversation/conversationMessages/directMessages out (inboxReloadOptions(conversationId)) and reads them again with reloadOpenConversation(id, aroundMessageId), which sends open_conversation (and conversation_around for the comment acted on) and resets the threads if another conversation came back. Never reload those props without open_conversation.

## A reload places its row in onBeforeUpdate, never with replaceProp
router.replaceProp in an onSuccess is a second commit, outside Inertia's response queue: a response landing within milliseconds (the open post, the counts) copies the old list back and the change is lost (#668). The inbox reloads change the list in the reload's own onBeforeUpdate (placedUnlessFiltersChanged()), so the row and the list are committed once, together. Give the prop a new object there: the props a partial reload did not ask for are the current page's own (tests/Browser/App/InboxLiveUpdatesTest.php "right after").
