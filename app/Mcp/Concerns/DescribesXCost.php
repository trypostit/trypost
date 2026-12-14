<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

trait DescribesXCost
{
    public const string X_COST_DESCRIPTION = 'On TryPost Cloud an X (Twitter) post is paid from the account\'s balance when it goes out. To check it before sending, save it as a draft and read x_cost (US dollars) from preview-post-tool; when get-balance-tool is listed, compare it with the balance (workspace admins). An X post the balance does not cover fails, and is sent again from the TryPost app once the balance is topped up.';
}
