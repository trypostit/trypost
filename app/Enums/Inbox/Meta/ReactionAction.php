<?php

declare(strict_types=1);

namespace App\Enums\Inbox\Meta;

enum ReactionAction: string
{
    case React = 'react';
    case Unreact = 'unreact';
}
