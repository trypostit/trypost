<?php

declare(strict_types=1);

/*
| Lang keys rendered in at most three lines of their slot (an empty state's
| description, a notice line, a row of the notices popover) and the longest
| rendered translation allowed for each, in characters. The value is the
| longest translation when the key was added; raise it only after checking the
| copy still fits three lines in every locale.
*/

return [
    'inbox.notices.reconnect_one.message_access' => 99,
    'inbox.notices.reconnect_one.bluesky_message_access' => 124,
    'inbox.notices.reconnect_one_member' => 109,
    'inbox.notices.reconnect_many_member' => 90,
    'inbox.listening.waiting_member_description' => 105,
    'inbox.sync_error.messages_unavailable_description' => 126,
    'inbox.sync_error.messages_unavailable_member' => 153,
    'inbox.sync_error.permission_description' => 95,
    'inbox.sync_error.permission_member' => 94,
    'inbox.sync_error.failing_description' => 120,
    'inbox.sync_error.failing_member' => 148,
    'inbox.empty.description' => 93,
    'inbox.empty.member_description' => 106,
    'inbox.empty.mentions_description' => 82,
    'inbox.empty.mentions_member_description' => 100,
    'inbox.empty.messages_description' => 79,
    'inbox.empty.messages_member_description' => 94,
];
