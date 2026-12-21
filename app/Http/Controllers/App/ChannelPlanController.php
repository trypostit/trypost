<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Billing\ApplyChannelCount;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Billing\MoveChannelPlanRequest;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class ChannelPlanController extends Controller
{
    public function store(MoveChannelPlanRequest $request, ApplyChannelCount $applyChannelCount): Response
    {
        try {
            $applyChannelCount->movePlan($request->user()->account);
        } catch (ChannelChargeRefused) {
            throw ValidationException::withMessages(['channels' => __('billing.channels.errors.move_refused')]);
        }

        return response()->noContent();
    }
}
