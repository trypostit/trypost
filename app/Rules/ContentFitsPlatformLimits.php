<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Services\Social\ContentSanitizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Measures the sanitized text the publisher sends, not the stored HTML: the
 * editor stores HTML and per-platform rules (Telegram entity escaping) change
 * the length again.
 */
class ContentFitsPlatformLimits implements ValidationRule
{
    /**
     * @param  Collection<int|string, Platform|SocialAccount>  $targets
     * @param  array<int|string, array<string, mixed>|null>  $meta  Per-target meta, keyed like $targets
     * @param  array<int|string, string|null>  $contentTypes  Per-target content type value, keyed like $targets
     */
    public function __construct(private Collection $targets, private array $meta = [], private array $contentTypes = []) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $content = (string) $value;
        $reported = [];

        foreach ($this->targets as $targetKey => $target) {
            $account = $target instanceof SocialAccount ? $target : null;
            $platform = $account?->platform ?? $target;
            $contentType = ContentType::resolve(data_get($this->contentTypes, $targetKey));

            if (! $platform instanceof Platform || $contentType?->isCaptionless()) {
                continue;
            }

            $display = app(ContentSanitizer::class)->displayText($content, $platform);

            if (! isset($reported["{$platform->value}:hashtags"]) && $platform->hashtagOverflow($display) > 0) {
                $reported["{$platform->value}:hashtags"] = true;
                $fail(trans('posts.form.hashtags_exceed_platform', [
                    'platform' => $platform->label(),
                    'limit' => $platform->maxHashtags(),
                ]));
            }

            $limit = ContentType::maxContentLengthFor($account, $platform, $contentType);
            $reserved = $platform->reservedLength(data_get($this->meta, $targetKey));
            $key = "{$platform->value}:{$limit}:{$reserved}";

            if (isset($reported[$key])) {
                continue;
            }

            $over = ContentType::overflowFor($account, $platform, $contentType, $display, $reserved);

            if ($over === 0) {
                continue;
            }

            $reported[$key] = true;
            $fail(trans('posts.form.content_exceeds_platform', [
                'platform' => $platform->label(),
                'limit' => $limit,
                'over' => $over,
            ]));
        }
    }
}
