<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ShareLink\Source;
use App\Enums\ShareLink\Status;
use App\Enums\ShareLink\Type;
use App\Enums\SocialAccount\Platform;
use Database\Factories\ShareLinkFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property array{platforms?: list<string>}|null $settings
 */
class ShareLink extends Model
{
    /** @use HasFactory<ShareLinkFactory> */
    use HasFactory, HasUuids;

    public const int TOKEN_LENGTH = 8;

    public const string TOKEN_PATTERN = '[A-Za-z0-9]{8}';

    public const int DEFAULT_EXPIRY_SECONDS = 3600;

    public const array EXPIRY_OPTIONS_SECONDS = [3600, 86400, 604800];

    protected $fillable = [
        'created_by',
        'source',
        'type',
        'label',
        'token',
        'token_hash',
        'settings',
        'expires_at',
    ];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return [
            'source' => Source::class,
            'type' => Type::class,
            'token' => 'encrypted',
            'settings' => 'array',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function shareable(): MorphTo
    {
        return $this->morphTo();
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', self::hashToken($token))->first();
    }

    /**
     * Keyed with the app key, so a copy of the database alone cannot be used to
     * recover the short tokens by brute force.
     */
    public static function hashToken(string $token): string
    {
        return hash_hmac('sha256', $token, (string) config('app.key'));
    }

    public function url(): string
    {
        return route('share.show', $this->token);
    }

    public function status(): Status
    {
        if (filled($this->revoked_at)) {
            return Status::Revoked;
        }

        if ($this->expires_at->lte(now())) {
            return Status::Expired;
        }

        return Status::Active;
    }

    public function isUsable(): bool
    {
        if ($this->status() !== Status::Active) {
            return false;
        }

        $workspace = $this->workspace;

        if (blank($workspace) || ! $workspace->account?->hasAppAccess()) {
            return false;
        }

        return (bool) $this->creator?->can('manageAccounts', $workspace);
    }

    public function allowsPlatform(Platform $platform): bool
    {
        $platforms = data_get($this->settings, 'platforms');

        if (blank($platforms)) {
            return true;
        }

        return collect($platforms)->contains($platform->network());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function platformOptions(): array
    {
        return collect(Platform::connectableOptions())
            ->filter(fn (array $option): bool => $this->allowsPlatform(Platform::from($option['value'])))
            ->values()
            ->all();
    }
}
