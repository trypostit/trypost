<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status as PostStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Mail\XPostBlocked;
use App\Models\Account;
use App\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendXPostBlockedDigest implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 7200;

    public function __construct(public Account $account, public string $hourStartsAt)
    {
        $this->onQueue('wallet');
    }

    public function uniqueId(): string
    {
        return "{$this->account->id}:{$this->hourStartsAt}";
    }

    public function handle(): void
    {
        $from = CarbonImmutable::parse($this->hourStartsAt);

        $postIds = Post::query()
            ->whereIn('workspace_id', $this->account->workspaces()->select('id'))
            ->where('status', PostStatus::Failed)
            ->where('publish_status', PublishStatus::Failed)
            ->where('error_context->category', ErrorCategory::InsufficientBalance->value)
            ->where('publication_updated_at', '>=', $from)
            ->where('publication_updated_at', '<', $from->addHour())
            ->pluck('id')
            ->all();

        if ($postIds === []) {
            return;
        }

        Mail::to($this->account->owner)->queue(new XPostBlocked($this->account->walletOrCreate(), $postIds));
    }
}
