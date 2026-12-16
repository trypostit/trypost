<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Models\Offer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Lang;

/**
 * The offer's copy lives in lang/<locale>/offers.php. The page has no
 * fallback language, so each key is checked in the current locale only and
 * the page never prints a raw key.
 *
 * @mixin Offer
 */
class OfferResource extends JsonResource
{
    /**
     * @return array{key: string, has_banner: bool, has_checkout_copy: bool, has_unit: bool, has_terms: bool}
     */
    public function toArray(Request $request): array
    {
        $key = $this->langKey();

        return [
            'key' => $key,
            'has_banner' => $this->show_banner && $this->hasEveryCopy($key, Offer::BANNER_COPY),
            'has_checkout_copy' => $this->hasEveryCopy($key, Offer::CHECKOUT_COPY),
            'has_unit' => $this->hasCopy("offers.{$key}.unit"),
            'has_terms' => $this->hasCopy("offers.{$key}.terms"),
        ];
    }

    private function hasCopy(string $key): bool
    {
        return Lang::has($key, null, false);
    }

    /** @param  list<string>  $fields */
    private function hasEveryCopy(string $key, array $fields): bool
    {
        return collect($fields)->every(fn (string $field): bool => $this->hasCopy("offers.{$key}.{$field}"));
    }
}
