<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Billing\PreviewChannelCharge;
use App\Http\Requests\App\Billing\PreviewChannelChargeRequest;
use App\Http\Resources\App\ChannelChargeResource;
use Symfony\Component\HttpFoundation\Response;

class ChannelChargeController extends Controller
{
    public function show(PreviewChannelChargeRequest $request, PreviewChannelCharge $preview): ChannelChargeResource
    {
        $charge = $preview->execute($request->user()->accountOrFail(), $request->integer('channels'));

        abort_if(blank($charge), Response::HTTP_NOT_FOUND);

        return ChannelChargeResource::make($charge);
    }
}
