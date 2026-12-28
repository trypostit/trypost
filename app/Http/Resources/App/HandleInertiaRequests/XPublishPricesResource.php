<?php

declare(strict_types=1);

namespace App\Http\Resources\App\HandleInertiaRequests;

use App\Enums\Wallet\Operation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class XPublishPricesResource extends JsonResource
{
    /**
     * @return array{post_create_micros: int, post_create_with_link_micros: int, media_metadata_create_micros: int, direct_message_create_micros: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'post_create_micros' => Operation::XPostCreate->priceMicros(),
            'post_create_with_link_micros' => Operation::XPostCreateWithLink->priceMicros(),
            'media_metadata_create_micros' => Operation::XMediaMetadataCreate->priceMicros(),
            'direct_message_create_micros' => Operation::XDirectMessageCreate->priceMicros(),
        ];
    }
}
