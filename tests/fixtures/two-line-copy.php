<?php

declare(strict_types=1);

/*
| Lang keys rendered in at most two lines of their slot (an empty state's title
| or description, a notice line) and the longest rendered translation allowed
| for each, in characters. The value is the longest translation when the key
| was added; raise it only after checking the copy still fits two lines in
| every locale.
*/

return [
    'inbox.empty.title' => 50,
    'inbox.empty.mentions_title' => 44,
    'inbox.empty.messages_title' => 38,
    'inbox.listening.title' => 40,
    'inbox.listening.reviews_title' => 37,
    'inbox.mentions.listening_title' => 38,
    'inbox.direct_messages.listening_title' => 37,
    'inbox.listening.waiting_title' => 51,
    'inbox.listening.reviews_waiting_title' => 51,
    'inbox.mentions.waiting_title' => 51,
    'inbox.direct_messages.waiting_title' => 51,
    'inbox.listening.description' => 81,
    'inbox.listening.reviews_description' => 73,
    'inbox.mentions.listening_description' => 78,
    'inbox.direct_messages.listening_description' => 77,
    'inbox.listening.waiting_description' => 67,
    'inbox.notices.attention_many' => 39,
    'inbox.notices.reconnect_one.comments' => 72,
    'inbox.notices.reconnect_one.reviews' => 80,
    'inbox.notices.reconnect_one.mentions' => 75,
    'inbox.notices.reconnect_one.messages' => 72,
    'inbox.notices.reconnect_many' => 67,
    'inbox.sync_error.messages_unavailable_title' => 69,
    'inbox.sync_error.title_comments' => 62,
    'inbox.sync_error.title_reviews' => 65,
    'inbox.sync_error.title_mentions' => 63,
    'inbox.sync_error.title_messages' => 62,
];
