<?php

declare(strict_types=1);

namespace App\Enums\User;

enum ProfileTab: string
{
    case Profile = 'profile';
    case Login = 'login';
    case Sessions = 'sessions';
}
