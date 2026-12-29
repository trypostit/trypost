---
paths:
  - 'resources/js/lib/app/inbox/**'
---

# Lib

## Inertia v3 sends reset keys as partial data
Inertia v3 adds every `reset` key to X-Inertia-Partial-Data, so a router visit with `reset` becomes a partial reload of only those props. A filter visit in the inbox therefore passes `only: INBOX_PAGE_KEYS` (every page prop) together with `reset: INBOX_SCROLL_KEYS`; without it the filters, view and counts keep their old values (tests/Browser/App/InboxTest.php "picking a status updates the filter").

## Inbox reloads name the open conversation
On the index route the server picks a default post/conversation by sort, which moves after an action. So every action and realtime reload leaves conversation/conversationMessages/directMessages out (inboxReloadOptions(conversationId)) and reads them again with reloadOpenConversation(id, aroundMessageId), which sends open_conversation (and conversation_around for the comment acted on) and resets the threads if another conversation came back. Never reload those props without open_conversation.

## A replaceProp in an onSuccess is always returned
router.replaceProp commits outside Inertia's response queue, so a response landing within milliseconds copies the old list back and the change is lost (#668). The queue waits for the promise onSuccess returns, so in the inbox a list changes only through replaceListProp(), and the onSuccess returns it (tests/Browser/App/InboxLiveUpdatesTest.php "right after its row" and "right after its card").
