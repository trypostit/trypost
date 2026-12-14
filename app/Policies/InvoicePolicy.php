<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class InvoicePolicy
{
    public function view(User $user, Invoice $invoice): Response
    {
        if ($invoice->account_id !== $user->account_id) {
            return Response::denyAsNotFound();
        }

        if (! $user->can('manageBilling', $invoice->account)) {
            return Response::deny();
        }

        return Response::allow();
    }
}
