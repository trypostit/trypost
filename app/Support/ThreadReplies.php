<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Media\ResolveWorkspaceMedia;
use App\Dto\MediaItem;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Rules\ContentTypeCompatibleWithMedia;
use App\Services\Social\ContentSanitizer;
use App\Support\Social\Poll;
use App\Support\Social\ThreadProgress;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Replies that follow a post as a thread (`meta.thread_replies`), on the
 * networks that let an app reply to its own post (each network's `replies`
 * setting in `config/trypost.php`). Each reply is `{text, media}`; its media
 * belongs to that reply and follows the rules of the network's reply content
 * type. A reply stored as a bare string is a text-only reply. On X, Mastodon
 * and Threads a reply may carry a poll instead of media (`{text, media, poll}`),
 * following that network's `Poll` rules with the reply text as its question.
 */
class ThreadReplies
{
    /** The most replies any network takes; each network's own cap is its `replies.max` setting. */
    public const int MAX_REPLIES = 24;

    /**
     * The content type a reply publishes as. A network chains replies only
     * when it has one.
     */
    public static function replyContentType(?Platform $platform): ?ContentType
    {
        return match ($platform) {
            Platform::Bluesky => ContentType::BlueskyPost,
            Platform::Mastodon => ContentType::MastodonPost,
            Platform::X => ContentType::XPost,
            Platform::Threads => ContentType::ThreadsPost,
            Platform::Instagram, Platform::InstagramFacebook => ContentType::InstagramComment,
            Platform::LinkedIn, Platform::LinkedInPage => ContentType::LinkedInComment,
            default => null,
        };
    }

    /**
     * Whether the network takes replies: its `replies.max` setting, and, when
     * replies need a scope, the connect asks for it (`ChannelPermissions::enabled()`).
     */
    public static function supports(?Platform $platform): bool
    {
        if (self::maxReplies($platform) === 0) {
            return false;
        }

        return ChannelPermissions::enabled($platform, GatedFeature::ThreadReplies);
    }

    /** How many replies follow a post on the network (its `replies.max` setting). */
    public static function maxReplies(?Platform $platform): int
    {
        if (blank($platform)) {
            return 0;
        }

        return (int) config("trypost.platforms.{$platform->value}.replies.max", 0);
    }

    public static function supportsPostType(Platform $platform, ContentType $type): bool
    {
        return blank(self::unsupportedKey($platform, $type));
    }

    /** The reason a post cannot take replies on the network, as a translation key. */
    public static function unsupportedKey(Platform $platform, ContentType $type): ?string
    {
        if (! self::supports($platform)) {
            return self::repliesOffKey($platform);
        }

        return config("trypost.platforms.{$platform->value}.replies.standalone_types.{$type->value}");
    }

    /** The translation key for a network that takes no replies, in its own words: comments or a thread. */
    private static function repliesOffKey(Platform $platform): string
    {
        if (self::replyContentType($platform)?->isComment()) {
            return 'posts.form.thread.comment_unsupported';
        }

        return 'posts.form.thread.unsupported';
    }

    /**
     * @return list<array{text: string, media: list<array<string, mixed>>, poll?: array{options: list<string>, duration_minutes?: int}}>
     */
    public static function of(mixed $meta): array
    {
        return array_values(array_map(
            self::reply(...),
            (array) data_get($meta, 'thread_replies', []),
        ));
    }

    /**
     * @return array{text: string, media: list<array<string, mixed>>, poll?: array{options: list<string>, duration_minutes?: int}}
     */
    public static function reply(mixed $reply): array
    {
        if (is_string($reply)) {
            return ['text' => $reply, 'media' => []];
        }

        $text = data_get($reply, 'text');
        $poll = data_get($reply, 'poll');

        $normalized = [
            'text' => is_string($text) ? $text : '',
            'media' => array_values(array_filter((array) data_get($reply, 'media', []), is_array(...))),
        ];

        if (is_array($poll) && filled($poll)) {
            $normalized['poll'] = Poll::normalize($poll);
        }

        return $normalized;
    }

    /**
     * The network's reply poll format also applies to stored drafts
     * while the installation has replies disabled.
     *
     * @return class-string<Poll>|null
     */
    public static function replyPoll(?Platform $platform): ?string
    {
        if (self::replyContentType($platform) === null) {
            return null;
        }

        return Poll::for($platform);
    }

    /**
     * Whether a reply is a poll (`of()` drops an empty one).
     *
     * @param  array<string, mixed>  $reply
     */
    public static function hasPoll(array $reply): bool
    {
        return filled(data_get($reply, 'poll'));
    }

    /**
     * The replies as the network keeps them: each poll with only what that
     * network's polls take, or no polls on a network whose replies cannot be
     * polls.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function forNetwork(?Platform $platform, array $meta): array
    {
        if (blank(data_get($meta, 'thread_replies'))) {
            return $meta;
        }

        $poll = self::replyPoll($platform);

        $meta['thread_replies'] = collect(self::of($meta))
            ->map(function (array $reply) use ($poll): array {
                if (! self::hasPoll($reply)) {
                    return $reply;
                }

                if (blank($poll)) {
                    return Arr::except($reply, 'poll');
                }

                return [...$reply, 'poll' => $poll::forNetwork(data_get($reply, 'poll'))];
            })
            ->all();

        return $meta;
    }

    /**
     * What no reply poll may store, even as a draft (repeated choices, a
     * choice or a length beyond what the network takes), keyed by field.
     *
     * @return array<string, string>
     */
    public static function pollFormatErrors(?Platform $platform, ?array $meta): array
    {
        $poll = self::replyPoll($platform);

        if (blank($poll)) {
            return [];
        }

        return collect(self::of($meta))
            ->filter(self::hasPoll(...))
            ->flatMap(fn (array $reply, int $index): array => $poll::formatErrors($reply, "thread_replies.{$index}."))
            ->all();
    }

    /**
     * A reply poll carries no media, drafts included. A network whose replies
     * cannot be polls drops them on save.
     *
     * @return array<string, string>
     */
    public static function pollMediaErrors(?Platform $platform, ?array $meta): array
    {
        if (blank(self::replyPoll($platform))) {
            return [];
        }

        return collect(self::of($meta))
            ->filter(fn (array $reply): bool => self::hasPoll($reply) && filled($reply['media']))
            ->mapWithKeys(fn (array $reply, int $index): array => ["thread_replies.{$index}.media" => __('posts.errors.media_not_accepted')])
            ->all();
    }

    /**
     * @param  array{text: string, media: list<array<string, mixed>>}  $reply
     * @return Collection<int, MediaItem>
     */
    public static function mediaItems(array $reply): Collection
    {
        return collect($reply['media'])->map(fn (array $item): MediaItem => MediaItem::fromArray($item));
    }

    /**
     * The replies as the publisher sends them, each with the hash its
     * checkpoint (`ThreadProgress`) is kept under.
     *
     * @return list<array{text: string, media: Collection<int, MediaItem>, poll: ?array<string, mixed>, hash: string}>
     */
    public static function toPublish(Post $post): array
    {
        if (! self::supports($post->platform)) {
            return [];
        }

        $sanitizer = app(ContentSanitizer::class);

        return collect(self::of($post->meta))
            ->map(function (array $reply) use ($post, $sanitizer): array {
                $text = $sanitizer->sanitize(data_get($reply, 'text'), $post->platform);
                $media = self::mediaItems($reply);
                $poll = data_get($reply, 'poll');

                return [
                    'text' => $text,
                    'media' => $media,
                    'poll' => $poll,
                    'hash' => ThreadProgress::hash($text, $media->map(fn (MediaItem $item): string => $item->id)->all(), $poll),
                ];
            })
            ->all();
    }

    /**
     * Each reply is measured like the post itself: sanitized text plus what the
     * network counts besides it (the Mastodon content warning every reply repeats),
     * against the account's limit when the account is known (X long posts).
     * A reply needs text or media, and the post a type that takes replies. The
     * scope a network may ask for replies is `ChannelPermissions`'.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function violation(Platform $platform, ContentType $type, mixed $meta, ?SocialAccount $account = null): ?array
    {
        $replies = self::of($meta);

        if (blank($replies)) {
            return null;
        }

        $unsupported = self::unsupportedKey($platform, $type);

        if (filled($unsupported)) {
            return ['thread_replies', __($unsupported)];
        }

        if (count($replies) > self::maxReplies($platform)) {
            return ['thread_replies', trans_choice('posts.form.thread.too_many', self::maxReplies($platform), ['max' => self::maxReplies($platform)])];
        }

        $reserved = $platform->reservedLength(is_array($meta) ? $meta : null);
        foreach ($replies as $index => $reply) {
            $violation = self::replyViolation($reply, $platform, $account, $reserved);

            if (filled($violation)) {
                [$field, $message] = $violation;

                return [self::replyKey($index, $field), $message];
            }
        }

        return null;
    }

    /**
     * The validation key of a reply (`thread_replies.0`), or of one of its
     * fields (`thread_replies.0.poll.options`).
     */
    private static function replyKey(int $index, ?string $field): string
    {
        if (blank($field)) {
            return "thread_replies.{$index}";
        }

        return "thread_replies.{$index}.{$field}";
    }

    /**
     * Why one reply cannot go: a poll is checked as a poll, any other reply
     * needs text or media and must fit the account's limit. The field is
     * relative to the reply (null for the reply itself).
     *
     * @param  array{text: string, media: list<array<string, mixed>>, poll?: array<string, mixed>}  $reply
     * @return array{0: string|null, 1: string}|null
     */
    private static function replyViolation(array $reply, Platform $platform, ?SocialAccount $account, int $reserved): ?array
    {
        $poll = self::replyPoll($platform);

        if (filled($poll) && self::hasPoll($reply)) {
            return self::pollReplyViolation($poll, $reply, $account, $reserved);
        }

        $type = self::replyContentType($platform);

        if (filled(Str::trim($reply['text']))) {
            return self::lengthViolation($reply['text'], $platform, $account, $type, $reserved);
        }

        if (filled($reply['media'])) {
            return null;
        }

        if ($type?->isComment()) {
            return [null, __('posts.form.thread.comment_empty')];
        }

        return [null, __('posts.form.thread.reply_empty')];
    }

    /**
     * A reply poll needs its question (the reply's text) within the poll's cap,
     * and choices and a length the network accepts.
     *
     * @param  class-string<Poll>  $poll
     * @param  array{text: string, media: list<array<string, mixed>>, poll?: array<string, mixed>}  $reply
     * @return array{0: string|null, 1: string}|null
     */
    private static function pollReplyViolation(string $poll, array $reply, ?SocialAccount $account, int $reserved): ?array
    {
        $questionViolation = $poll::questionViolation($reply['text']);

        if (filled($questionViolation)) {
            return [null, $questionViolation];
        }

        return self::lengthViolation($reply['text'], $poll::platform(), $account, $poll::contentType(), $reserved)
            ?? $poll::firstViolation($reply);
    }

    /**
     * A reply's text over its limit, measured as the network counts it.
     *
     * @return array{0: null, 1: string}|null
     */
    private static function lengthViolation(string $text, Platform $platform, ?SocialAccount $account, ?ContentType $type, int $reserved): ?array
    {
        $display = app(ContentSanitizer::class)->displayText($text, $platform);
        if ($type?->isComment() && blank(Str::trim($display))) {
            return [null, __('posts.form.thread.comment_empty')];
        }

        $over = ContentType::overflowFor($account, $platform, $type, $display, $reserved);

        if ($over === 0) {
            return null;
        }

        $limit = ContentType::maxContentLengthFor($account, $platform, $type) - $reserved;

        if ($type?->isComment()) {
            return [null, __('posts.form.thread.comment_too_long', ['limit' => $limit, 'over' => $over])];
        }

        return [null, __('posts.form.thread.reply_too_long', ['limit' => $limit, 'over' => $over])];
    }

    /**
     * Each reply's media against the reply content type, keyed
     * `thread_replies.{n}.media`. A reply poll takes no media at all, which
     * `pollMediaErrors()` reports, so it is left out here.
     *
     * @return array<string, string>
     */
    public static function mediaErrors(?Platform $platform, mixed $meta, ?Workspace $workspace): array
    {
        $contentType = self::replyContentType($platform);

        if ($contentType === null) {
            return [];
        }

        $errors = [];
        $pollsTakeReplies = filled(self::replyPoll($platform));

        foreach (self::of($meta) as $index => $reply) {
            $key = "thread_replies.{$index}.media";

            if ($pollsTakeReplies && self::hasPoll($reply)) {
                continue;
            }
            $count = count($reply['media']);

            if ($count > $contentType->maxMediaCount()) {
                $errors[$key] = __('posts.form.warnings.max_files_exceeded', ['max' => $contentType->maxMediaCount(), 'current' => $count]);

                continue;
            }

            if ($count > 0) {
                $errors = [...$errors, ...ContentTypeCompatibleWithMedia::errorsFor(
                    [['key' => $key, 'content_type' => $contentType->value]],
                    self::withStoredFiles($reply['media'], $workspace),
                    $workspace,
                )];
            }
        }

        return $errors;
    }

    /**
     * The REST API and MCP send a reply's media as references (`{upload_token}`
     * or `{id}`), so the item says nothing about the file. Each reference is
     * read from its row in the workspace, the way the web composer sends it,
     * so the reply is measured against the file it points to.
     *
     * @param  list<array<string, mixed>>  $media
     * @return list<array<string, mixed>>
     */
    private static function withStoredFiles(array $media, ?Workspace $workspace): array
    {
        $references = collect($media)->filter(fn (array $item): bool => blank(data_get($item, 'type')) && blank(data_get($item, 'mime_type')));

        if ($workspace === null || $references->isEmpty()) {
            return $media;
        }

        $byToken = ResolveWorkspaceMedia::byUploadTokens($workspace, $references->pluck('upload_token')->filter(fn (mixed $token): bool => is_string($token) && $token !== '')->values()->all());
        $byId = ResolveWorkspaceMedia::execute($workspace, $references->pluck('id')->filter(fn (mixed $id): bool => is_string($id) && Str::isUuid($id))->values()->all());

        return array_map(function (array $item) use ($byToken, $byId): array {
            if (filled(data_get($item, 'type')) || filled(data_get($item, 'mime_type'))) {
                return $item;
            }

            $row = filled(data_get($item, 'upload_token'))
                ? $byToken->get(data_get($item, 'upload_token'))
                : $byId->get(data_get($item, 'id'));

            return $row === null ? $item : [...MediaItem::fromMedia($row)->toArray(), ...$item];
        }, $media);
    }
}
