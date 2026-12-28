---
paths:
  - 'app/Actions/SavedReply/**'
---

# Saved Reply

## Saved replies belong to the inbox
Saved replies (saved_replies) follow the Inbox feature flag (off too on an install with no inbox network, App\Features\Inbox::before()): web and API routes answer 403 (EnsureFeaturesAreActive::using(Inbox::class)) and the MCP tools are not registered (#[RequiresFeature(Inbox::class)]) without it. Managing and using them needs WorkspacePolicy::publishDirectly (the inbox reply gate). The inbox gets them through the `savedReplies` once prop (InboxSavedRepliesResource, key = count+max(updated_at) withTrashed + a cache version SavedReplyVersionObserver bumps); pickers merge replies created inline through composables/app/inbox/useSavedReplies.ts until the next visit. Variables {name}, {first_name}, {username} are filled on insert (lib/app/savedReplies.ts), never stored filled.
