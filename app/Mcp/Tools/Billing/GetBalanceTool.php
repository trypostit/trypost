<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Billing;

use App\Http\Resources\Api\BalanceResource;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Models\Workspace;
use App\Support\Wallet\WalletBilling;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly(true)]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
#[Description('Get the prepaid balance of the account that owns the current workspace: balance_micros (integer micro-dollars, 1 USD = 1,000,000), balance (formatted USD, negative when overdrawn) and auto_top_up (enabled, threshold_micros, amount_micros, monthly_limit_micros; null when not set). The balance pays for X (Twitter) API usage. Not available on self-hosted installs.')]
class GetBalanceTool extends Tool
{
    use AuthorizesMcpTool;

    public function handle(Request $request): Response|ResponseFactory
    {
        if (! WalletBilling::isEnabled()) {
            return Response::error('The balance is not available on self-hosted installs.');
        }

        $workspace = $this->authorizeCurrentWorkspace($request, 'manageTeam');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        return Response::structured(BalanceResource::make($workspace->account->wallet)->resolve());
    }
}
