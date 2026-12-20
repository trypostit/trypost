<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Models\Post;
use App\Support\PostPlatformMetaRules;
use Illuminate\Support\Arr;

class DuplicatePost
{
    /**
     * The original's content, media, labels, channel and settings, ready for
     * CreateChannelPost.
     *
     * @return array<string, mixed>
     */
    public static function destination(Post $original): array
    {
        return [
            'content' => $original->content,
            'media' => array_map(fn (array $item): array => [
                'id' => data_get($item, 'id'),
                'meta' => data_get($item, 'meta'),
                ...array_intersect_key($item, array_flip(['source', 'source_meta'])),
            ], $original->media ?? []),
            'social_account_id' => $original->social_account_id,
            'content_type' => $original->content_type->value,
            'meta' => Arr::except($original->meta ?? [], PostPlatformMetaRules::SYSTEM_KEYS),
            'label_ids' => $original->labels()->pluck('workspace_labels.id')->all(),
            'legacy_media' => $original->media ?? [],
        ];
    }
}
