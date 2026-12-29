<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Account;
use App\Models\User;
use App\Support\Admin\Impersonation;
use Illuminate\Auth\Access\Response;

class AccountPolicy
{
    public function update(User $user, Account $account): bool
    {
        return $user->id === $account->owner_id;
    }

    public function manageBilling(User $user, Account $account): bool
    {
        return $user->id === $account->owner_id;
    }

    public function changeChannelBilling(User $user, Account $account): bool
    {
        if (Impersonation::isActive()) {
            return false;
        }

        return $this->manageBilling($user, $account);
    }

    public function useAi(User $user, Account $account): Response
    {
        if (config('trypost.self_hosted')) {
            return Response::allow();
        }

        if (! $account->hasAppAccess()) {
            return Response::deny(__('billing.flash.subscription_required'));
        }

        return Response::allow();
    }

    public function topUpWallet(User $user, Account $account): Response
    {
        if ($user->id !== $account->owner_id) {
            return Response::deny();
        }

        if (! $account->hasActiveSubscription()) {
            return Response::deny(__('billing.wallet.subscription_required'));
        }

        return Response::allow();
    }

    public function swapPlan(User $user, Account $account): Response
    {
        if ($user->id !== $account->owner_id) {
            return Response::deny(__('billing.flash.cannot_manage'));
        }

        if (! $account->subscribed(Account::SUBSCRIPTION_NAME) && ! $account->onGenericTrial()) {
            return Response::deny(__('billing.flash.subscription_required'));
        }

        return Response::allow();
    }
}
