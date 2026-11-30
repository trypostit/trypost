<?php

declare(strict_types=1);

namespace App\Actions\ShareLink;

use App\Enums\ShareLink\Source;
use App\Enums\ShareLink\Type;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class CreateShareLink
{
    private const int TOKEN_ATTEMPTS = 3;

    /**
     * @param  array{label?: ?string, expires_in?: ?int, platforms?: ?list<string>}  $data
     */
    public static function execute(Workspace $workspace, User $creator, Source $source, array $data): ShareLink
    {
        $platforms = data_get($data, 'platforms');

        return retry(self::TOKEN_ATTEMPTS, function () use ($workspace, $creator, $source, $data, $platforms): ShareLink {
            $token = Str::random(ShareLink::TOKEN_LENGTH);

            return $workspace->shareLinks()->create([
                'created_by' => $creator->id,
                'source' => $source,
                'type' => Type::ChannelConnection,
                'label' => data_get($data, 'label'),
                'token' => $token,
                'token_hash' => ShareLink::hashToken($token),
                'settings' => filled($platforms) ? ['platforms' => array_values($platforms)] : null,
                'expires_at' => now()->addSeconds((int) (data_get($data, 'expires_in') ?? ShareLink::DEFAULT_EXPIRY_SECONDS)),
            ]);
        }, when: fn (mixed $exception): bool => $exception instanceof UniqueConstraintViolationException);
    }
}
