<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

trait DescribesXAnalytics
{
    public const string X_ANALYTICS_DESCRIPTION = 'analytics_enabled (list-social-accounts-tool) is false on an X channel whose X analytics the account owner has not turned on (TryPost Cloud, where X reads are paid from the balance): its numbers then stop at the last update, and only the owner can turn it on, in the TryPost app; turning it on fetches no earlier history. An X channel with it on also stops reading while the balance cannot pay. It is true on every other channel.';
}
