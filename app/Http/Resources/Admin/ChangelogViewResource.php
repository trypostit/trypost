<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\ChangelogEntryView;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ChangelogEntryView
 */
class ChangelogViewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->entry->id,
            'slug' => $this->entry->slug,
            'title' => $this->entry->title,
            'cover_url' => $this->entry->coverUrl(),
            'viewed_at' => $this->created_at?->toIso8601String(),
            'reaction' => $this->reaction?->value,
        ];
    }
}
