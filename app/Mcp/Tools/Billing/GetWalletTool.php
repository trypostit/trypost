<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Billing;

use App\Http\Resources\Api\WalletResource;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Models\Wallet;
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
#[Description('Get the prepaid wallet of the account that owns the current workspace: balance_micros (integer micro-dollars, 1 USD = 1,000,000), balance (formatted USD, negative when overdrawn) and auto_top_up (enabled, threshold_micros, amount_micros, monthly_limit_micros; null when not set). The wallet pays for X (Twitter) API usage. Not available on self-hosted installs.')]
class GetWalletTool extends Tool
{
    use AuthorizesMcpTool;

    public function handle(Request $request): Response|ResponseFactory
    {
        if (! WalletBilling::applies()) {
            return Response::error('The wallet is not available on self-hosted installs.');
        }

        $workspace = $this->authorizeCurrentWorkspace($request, 'manageTeam');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        return Response::structured(WalletResource::make($workspace->account->wallet ?? new Wallet)->resolve());
    }
}
