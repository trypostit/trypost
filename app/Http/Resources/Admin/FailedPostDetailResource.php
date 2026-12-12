<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Actions\Post\RetryFailedPost;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use Illuminate\Http\Request;

/**
 * @mixin Post
 */
class FailedPostDetailResource extends PostResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $retry = app(RetryFailedPost::class);

        return [
            ...parent::toArray($request),
            'channel_status' => $this->socialAccount?->status->value,
            'error_message' => $this->error_message,
            'error_category' => (ErrorCategory::tryFromContext($this->error_context) ?? ErrorCategory::Unknown)->value,
            'error_context' => $this->error_context,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'failed_at' => $this->publication_updated_at?->toIso8601String(),
            'retryable' => ! $this->resource->isHeldByLoadedBlock() && $retry->isRetryable($this->resource),
            'retry_check' => $retry->check($this->resource)?->value,
        ];
    }
}
