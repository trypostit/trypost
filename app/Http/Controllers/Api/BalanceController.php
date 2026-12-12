<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\BalanceResource;
use Illuminate\Http\Request;

class BalanceController extends Controller
{
    public function show(Request $request): BalanceResource
    {
        return new BalanceResource($request->user()->currentWorkspace->account->wallet);
    }
}
