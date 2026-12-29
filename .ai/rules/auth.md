---
paths:
  - app/Http/Controllers/Auth/GoogleBusinessController.php
  - 'app/Http/Controllers/Auth/**'
---

# Auth

## Connection tokens live only in the pending connection
Google Business (like every redirect network) keeps its access and refresh tokens inside `PendingConnection` (session key `social_connect`) between the callback and "Finish connection", never in a separate session bag. Every stop goes through `failConnection()` / `ConnectFlowException`, whose `fail()` drops the identities and their tokens; a successful finish forgets the whole pending connection. The location photo is read in `accountValues()` only for the locations the user picked, and a reconnect keeps the existing refresh_token when Google omits a new one.

## Finish returns to the page the connection started from
"Finish connection" (`SocialController@finish`) redirects to the `return_to` page kept in `PendingConnection` (route name, parameters and query; `finishedUrl()`), read before the pending connection is forgotten, and flashes `connectedChannel` so the posting-goal dialog opens wherever it lands for a new channel. A new connection drops `edit` from that page's query (the composer stays closed under the goal); a reconnect keeps it. A return page whose channel (`returnChannelId()`) is no longer in the workspace falls back to `app.channels.publish` of the connected channel. Close (X), Back, cancel, the error states, "Try again" and "Switch account" use the same page, query included.

## Bluesky requires a confirmed email before connection
Do not complete a Bluesky connection or reconnect unless emailConfirmed is explicitly true. TryPost requires the account to be eligible for video publishing even if text posting works. Recheck the authenticated session at Finish connection so pending logins and email changes cannot bypass the requirement. Existing accounts can lose email confirmation later: preserve unconfirmed_email as an actionable publish rejection instead of retrying or treating the session token as expired.
