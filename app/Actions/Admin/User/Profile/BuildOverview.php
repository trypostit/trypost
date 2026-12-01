<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Enums\User\PreviousSoftware;
use App\Models\User;
use App\Support\AttributionKeys;
use App\Support\Auth\DatabaseSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

class BuildOverview
{
    /** @return array<string, mixed> */
    public static function execute(User $user): array
    {
        $account = $user->account;
        $lastSession = DatabaseSession::listForUser($user)->first();

        return [
            'sign_in' => [
                'methods' => collect([
                    'password' => filled($user->getRawOriginal('password')),
                    'google' => filled($user->google_id),
                    'github' => filled($user->github_id),
                ])->filter()->keys()->all(),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            ],
            'signup' => [
                'at' => $user->created_at->toIso8601String(),
                'ip' => $user->registration_ip,
            ],
            'last_seen' => [
                'at' => transform(data_get($lastSession, 'last_activity'), fn (int $timestamp): string => CarbonImmutable::createFromTimestampUTC($timestamp)->toIso8601String()),
                'ip' => data_get($lastSession, 'ip_address'),
                'user_agent' => data_get($lastSession, 'user_agent'),
            ],
            'welcome' => [
                'persona' => $user->persona?->value,
                'goals' => collect($user->goals)->values()->all(),
                'previous_software' => transform($user->previous_software, fn (PreviousSoftware $software): string => self::softwareName($software)),
                'referral_source' => $user->referral_source?->value,
            ],
            'attribution' => collect(Arr::only($user->getAttributes(), AttributionKeys::all()))->filter()->all(),
            'preferences' => [
                'locale' => $user->locale?->value,
                'timezone' => $user->timezone,
                'theme' => $user->theme?->value,
                'time_format' => $user->time_format?->value,
                'week_starts_on' => $user->week_starts_on?->value,
                'default_post_action' => $user->default_post_action?->value,
            ],
            'lifecycle' => [
                'activated_at' => $account?->activated_at?->toIso8601String(),
                'first_paid_at' => $account?->first_paid_at?->toIso8601String(),
                'onboarding_completed_at' => $account?->onboarding_completed_at?->toIso8601String(),
            ],
            'links' => [
                'stripe_id' => $account?->stripe_id,
            ],
        ];
    }

    private static function softwareName(PreviousSoftware $software): string
    {
        return match ($software) {
            PreviousSoftware::None => 'None yet',
            PreviousSoftware::Other => 'Other',
            PreviousSoftware::Buffer, PreviousSoftware::Hootsuite, PreviousSoftware::Later, PreviousSoftware::Metricool, PreviousSoftware::Typefully,
            PreviousSoftware::Hypefury, PreviousSoftware::Publer, PreviousSoftware::Postiz, PreviousSoftware::SproutSocial, PreviousSoftware::SocialBee => (string) $software->brandName(),
        };
    }
}
