<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

enum MetaReactionAction: string
{
    case React = 'react';
    case Unreact = 'unreact';
}
