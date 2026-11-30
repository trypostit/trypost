<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ShareLink\Source;
use App\Enums\ShareLink\Type;
use App\Models\ShareLink;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ShareLink>
 */
class ShareLinkFactory extends Factory
{
    public function definition(): array
    {
        $token = Str::random(ShareLink::TOKEN_LENGTH);

        return [
            'workspace_id' => Workspace::factory(),
            'created_by' => null,
            'source' => Source::Web,
            'type' => Type::ChannelConnection,
            'label' => null,
            'token' => $token,
            'token_hash' => ShareLink::hashToken($token),
            'settings' => null,
            'expires_at' => now()->addHour(),
        ];
    }
}
