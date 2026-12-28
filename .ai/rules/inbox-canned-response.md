---
paths:
  - 'app/Actions/Inbox/*InboxCannedResponse*.php'
---

# Inbox Canned Response

## Canned responses belong to the inbox
Canned responses (inbox_canned_responses) follow the Inbox feature flag (off too on an install with no inbox network, App\Features\Inbox::before()): web and API routes answer 403 (EnsureFeaturesAreActive::using(Inbox::class)) and the MCP tools are not registered (#[RequiresFeature(Inbox::class)]) without it. Managing and using them needs WorkspacePolicy::publishDirectly (the inbox reply gate). The inbox gets them through the `cannedResponses` once prop (InboxCannedResponsesResource, key = count+max(updated_at) withTrashed + a cache version InboxCannedResponseVersionObserver bumps); pickers merge replies created inline through composables/app/inbox/useCannedResponses.ts until the next visit. Variables {name}, {first_name}, {username} are filled on insert (lib/app/cannedResponses.ts), never stored filled.
