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
#[Description('Get the prepaid balance of the account that owns the current workspace (workspace admins only): balance (in US dollars, negative when overdrawn), balance_formatted (the same, as text) and auto_top_up (enabled, and threshold, amount and monthly_limit in whole US dollars, null when not set). On TryPost Cloud the balance pays for X (Twitter): every X post, reply and image description when it goes out, and the X analytics reads of the channels whose analytics are on (analytics_enabled in list-social-accounts-tool); those reads also stop while the balance cannot pay for them. preview-post-tool gives what a post costs in x_cost. When the balance does not cover an X post, the post fails and its error_message says so; it is sent again from the TryPost app with its Retry button once the balance is topped up: no tool sends it again, and publish-post-tool refuses failed posts. Funds come from the account owner in the TryPost app (Billing, Balance tab) or from auto top-up; no tool adds funds.')]
class GetBalanceTool extends Tool
{
    use AuthorizesMcpTool;

    public function shouldRegister(): bool
    {
        return WalletBilling::isEnabled();
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'manageTeam');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        return Response::structured(BalanceResource::make($workspace->account->wallet)->resolve());
    }
}
