<?php

declare(strict_types=1);

/*
| Lang keys rendered in at most two lines of a narrow slot (an empty state's
| description, `max-w-xs` at text-sm, about 41 characters a line) and the
| longest rendered translation allowed for each, in characters. The value is
| the longest translation when the key was added; raise it only after
| checking the copy still fits two lines in every locale.
*/

return [
    'inbox.listening.description' => 81,
    'inbox.listening.reviews_description' => 73,
    'inbox.mentions.listening_description' => 78,
    'inbox.direct_messages.listening_description' => 77,
    'inbox.listening.waiting_description' => 64,
    'inbox.listening.reviews_waiting_description' => 65,
    'inbox.mentions.waiting_description' => 68,
    'inbox.direct_messages.waiting_description' => 65,
];
