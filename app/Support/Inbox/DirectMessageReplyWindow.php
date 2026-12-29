<?php

declare(strict_types=1);

namespace App\Support\Inbox;

use App\Models\InboxConversation;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\InboxDrivers;
use Carbon\CarbonImmutable;

final readonly class DirectMessageReplyWindow
{
    public function __construct(private InboxConversation $conversation) {}

    public static function forConversation(InboxConversation $conversation): self
    {
        return new self($conversation);
    }

    public function driver(): ?DirectMessageDriver
    {
        if (! $this->conversation->isDirectMessage()) {
            return null;
        }

        $driver = app(InboxDrivers::class)->forAccount($this->conversation->loadMissing('socialAccount')->socialAccount);

        if (! $driver instanceof DirectMessageDriver) {
            return null;
        }

        return $driver;
    }

    /**
     * Read now from the person's last message, never from the stored
     * `reply_window_ends_at`, which only caches it.
     */
    public function endsAt(): ?CarbonImmutable
    {
        return $this->driver()?->replyWindowEndsAt($this->conversation->last_inbound_at?->toImmutable());
    }

    /**
     * A network with a window accepts an answer only inside it; a
     * conversation the person never wrote in has none.
     */
    public function isOpen(): bool
    {
        $driver = $this->driver();

        if (blank($driver)) {
            return false;
        }

        if (! $driver->hasReplyWindow()) {
            return true;
        }

        return (bool) $this->endsAt()?->isFuture();
    }

    public function acceptsMessage(): bool
    {
        if (! $this->conversation->isDirectMessage()) {
            return false;
        }

        if (! $this->conversation->socialAccount?->acceptsDirectMessages()) {
            return false;
        }

        return $this->isOpen();
    }
}
