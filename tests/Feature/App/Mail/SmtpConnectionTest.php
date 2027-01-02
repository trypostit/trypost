<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

test('a queue worker checks an idle smtp connection before mail servers close it', function (): void {
    $transport = Mail::mailer('smtp')->getSymfonyTransport();

    expect((new ReflectionProperty(SmtpTransport::class, 'pingThreshold'))->getValue($transport))->toBeLessThan(60);
});
