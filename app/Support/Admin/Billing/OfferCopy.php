<?php

declare(strict_types=1);

namespace App\Support\Admin\Billing;

use App\Enums\User\Locale;
use App\Models\Offer;
use Illuminate\Support\Facades\Lang;

final class OfferCopy
{
    private const array REQUIRED = ['price', 'period', 'checkout_button'];

    private const array BANNER = ['name', 'headline'];

    /** @return list<string> */
    public static function missingLocales(Offer $offer): array
    {
        $key = $offer->langKey();
        $needed = self::REQUIRED;

        if ($offer->show_banner) {
            $needed = [...$needed, ...self::BANNER];
        }

        return collect(Locale::cases())
            ->filter(fn (Locale $locale): bool => collect($needed)
                ->contains(fn (string $field): bool => ! Lang::has("offers.{$key}.{$field}", $locale->value, false)))
            ->map(fn (Locale $locale): string => $locale->value)
            ->values()
            ->all();
    }
}
