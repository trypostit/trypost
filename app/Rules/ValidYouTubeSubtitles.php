<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Social\YouTubeSubtitles;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class ValidYouTubeSubtitles implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $key = YouTubeSubtitles::violation($value);

        if (filled($key)) {
            $fail($key)->translate();
        }
    }
}
