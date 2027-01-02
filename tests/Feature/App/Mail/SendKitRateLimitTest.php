<?php

declare(strict_types=1);

use App\Mail\PostPublished;
use App\Mail\PostPublishFailed;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\SyncQueue;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use SendKit\Client;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

beforeEach(function () {
    $this->freezeTime();
    config()->set('queue.default', 'database');
    config()->set('mail.default', 'sendkit');
    Queue::swap(Queue::getFacadeRoot()->queue);
    $this->worker = app('queue.worker');
    $this->workerOptions = new WorkerOptions(sleep: 0, maxTries: 1);
    $this->failedJobs = [];
    Queue::failing(function (JobFailed $event): void {
        $this->failedJobs[] = $event->job->resolveName();
    });

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $account = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);
    $this->post = Post::factory()->forAccount($account)->failed()->create();

    DB::table('jobs')->delete();
});

/**
 * @param  list<Response>  $responses
 */
function fakeSendKit(array $responses): MockHandler
{
    $handler = new MockHandler($responses);
    $client = new Client(
        'test-key',
        'https://api.sendkit.dev',
        new GuzzleClient([
            'handler' => HandlerStack::create($handler),
            'base_uri' => 'https://api.sendkit.dev',
        ]),
    );

    app()->instance(Client::class, $client);
    Mail::purge('sendkit');

    return $handler;
}

function sendKitRateLimitResponse(int $seconds): Response
{
    return new Response(429, ['Content-Type' => 'application/json'], json_encode([
        'message' => "Rate limit exceeded. Please retry after {$seconds} seconds.",
    ]));
}

function sendKitAcceptedResponse(): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'sent-email-uuid',
    ]));
}

function failSmtpMail(): void
{
    Mail::extend('smtp', fn (): TransportInterface => new class implements TransportInterface
    {
        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            throw new TransportException('Connection refused');
        }

        public function __toString(): string
        {
            return 'smtp://fail';
        }
    });
    Mail::purge('smtp');
}

test('a publish failure email waits for sendkit retry-after instead of failing the first attempt', function () {
    fakeSendKit([sendKitRateLimitResponse(42)]);

    Mail::to($this->user)->send(new PostPublishFailed($this->post));
    $this->worker->runNextJob('database', 'default', $this->workerOptions);

    $job = DB::table('jobs')->sole();

    expect((int) $job->available_at)->toBe(now()->addSeconds(42)->getTimestamp());
    expect($this->failedJobs)->toBe([]);
});

test('a published email waits for sendkit retry-after instead of failing the first attempt', function () {
    fakeSendKit([sendKitRateLimitResponse(15)]);

    Mail::to($this->user)->send(new PostPublished($this->post));
    $this->worker->runNextJob('database', 'default', $this->workerOptions);

    $job = DB::table('jobs')->sole();

    expect((int) $job->available_at)->toBe(now()->addSeconds(15)->getTimestamp());
    expect($this->failedJobs)->toBe([]);
});

test('a publish failure email sends after sendkit retry-after', function () {
    $handler = fakeSendKit([
        sendKitRateLimitResponse(42),
        sendKitAcceptedResponse(),
    ]);

    Mail::to($this->user)->send(new PostPublishFailed($this->post));
    $this->worker->runNextJob('database', 'default', $this->workerOptions);

    $this->travel(42)->seconds();
    $this->worker->runNextJob('database', 'default', $this->workerOptions);

    expect(Queue::connection('database')->size('default'))->toBe(0);
    expect($handler->count())->toBe(0);
    expect($this->failedJobs)->toBe([]);
});

test('a publish failure email stops retrying after the 24-hour sendkit window', function () {
    fakeSendKit([
        sendKitRateLimitResponse(42),
        sendKitRateLimitResponse(42),
    ]);

    Mail::to($this->user)->send(new PostPublishFailed($this->post));
    $this->worker->runNextJob('database', 'default', $this->workerOptions);

    $job = DB::table('jobs')->sole();

    expect((int) $job->available_at)->toBe(now()->addSeconds(42)->getTimestamp());
    expect($this->failedJobs)->toBe([]);

    $this->travel(86401)->seconds();
    $this->worker->runNextJob('database', 'default', $this->workerOptions);

    expect(Queue::connection('database')->size('default'))->toBe(0);
    expect($this->failedJobs)->toBe([PostPublishFailed::class]);
});

test('a failing non-mail job still fails on the first attempt', function () {
    dispatch(fn () => throw new RuntimeException('Job failed'));

    $this->worker->runNextJob('database', 'default', $this->workerOptions);

    expect(Queue::connection('database')->size('default'))->toBe(0);
    expect($this->failedJobs)->toHaveCount(1);
});

test('smtp mail still fails on the first attempt', function () {
    config()->set('mail.default', 'smtp');
    failSmtpMail();

    Mail::to($this->user)->send(new PostPublishFailed($this->post));
    $this->worker->runNextJob('database', 'default', $this->workerOptions);

    expect(Queue::connection('database')->size('default'))->toBe(0);
    expect($this->failedJobs)->toBe([PostPublishFailed::class]);
});

test('a job still queues when the queue has no connection name', function () {
    cache()->put('queued-without-connection', false);
    $queue = new SyncQueue;
    $queue->setContainer(app());

    $queue->push(fn () => cache()->put('queued-without-connection', true));

    expect(cache()->get('queued-without-connection'))->toBeTrue();
});

test('a sendkit refusal that is not a rate limit still fails the mail job on the first attempt', function () {
    fakeSendKit([
        new Response(422, ['Content-Type' => 'application/json'], json_encode([
            'message' => 'Validation failed',
        ])),
    ]);

    Mail::to($this->user)->send(new PostPublishFailed($this->post));
    $this->worker->runNextJob('database', 'default', $this->workerOptions);

    expect(Queue::connection('database')->size('default'))->toBe(0);
    expect($this->failedJobs)->toBe([PostPublishFailed::class]);
});
