<?php

declare(strict_types=1);

/*
| Lang keys rendered in at most three lines of a narrow slot (an empty state's
| description, `max-w-xs` at text-sm, about 41 characters a line) and the
| longest rendered translation allowed for each, in characters. The value is
| the longest translation when the key was added; raise it only after
| checking the copy still fits three lines in every locale.
*/

return [
    'inbox.empty.description' => 93,
    'inbox.empty.member_description' => 106,
    'inbox.empty.mentions_description' => 82,
    'inbox.empty.mentions_member_description' => 100,
    'inbox.empty.messages_description' => 79,
    'inbox.empty.messages_member_description' => 94,
];
