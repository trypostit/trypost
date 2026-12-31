<?php

declare(strict_types=1);

namespace App\Support\Mail;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

final class SendKitRateLimitedTransport implements TransportInterface
{
    public function __construct(private TransportInterface $inner) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        try {
            return $this->inner->send($message, $envelope);
        } catch (TransportExceptionInterface $exception) {
            SendKitRateLimit::handleTransportFailure($exception);

            throw $exception;
        }
    }

    public function __toString(): string
    {
        return (string) $this->inner;
    }
}
