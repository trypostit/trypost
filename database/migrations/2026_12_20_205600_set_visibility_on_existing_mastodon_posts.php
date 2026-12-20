<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PUBLIC = 'public';

    private const VISIBILITIES = ['public', 'unlisted', 'private'];

    public function up(): void
    {
        $this->setOnPosts();
        $this->setOnRepurposeDestinations();
    }

    public function down(): void {}

    private function setOnPosts(): void
    {
        DB::table('posts')
            ->where('platform', 'mastodon')
            ->select(['id', 'meta', 'origin'])
            ->chunkById(500, function (Collection $posts): void {
                foreach ($posts as $post) {
                    $meta = (array) json_decode((string) $post->meta, true);

                    if (filled(data_get($meta, 'visibility'))) {
                        continue;
                    }

                    $visibility = $this->visibilityFor($post);

                    if (blank($visibility)) {
                        continue;
                    }

                    DB::table('posts')->where('id', $post->id)->update(['meta' => json_encode([...$meta, 'visibility' => $visibility])]);
                }
            });
    }

    private function visibilityFor(object $post): ?string
    {
        if ($post->origin !== 'network') {
            return self::PUBLIC;
        }

        $providerMetadata = DB::table('analytics_publications')->where('post_id', $post->id)->value('provider_metadata');
        $reported = data_get((array) json_decode((string) $providerMetadata, true), 'visibility');

        if (! collect(self::VISIBILITIES)->containsStrict($reported)) {
            return null;
        }

        return $reported;
    }

    private function setOnRepurposeDestinations(): void
    {
        $mastodonAccountIds = DB::table('social_accounts')->where('platform', 'mastodon')->pluck('id');

        DB::table('repurposes')
            ->select(['id', 'destinations'])
            ->chunkById(500, function (Collection $repurposes) use ($mastodonAccountIds): void {
                foreach ($repurposes as $repurpose) {
                    $destinations = (array) json_decode((string) $repurpose->destinations, true);
                    $updated = collect($destinations)
                        ->map(fn (array $destination): array => $this->withVisibility($destination, $mastodonAccountIds))
                        ->all();

                    if ($updated === $destinations) {
                        continue;
                    }

                    DB::table('repurposes')->where('id', $repurpose->id)->update(['destinations' => json_encode($updated)]);
                }
            });
    }

    /**
     * @param  array<string, mixed>  $destination
     * @param  Collection<int, string>  $mastodonAccountIds
     * @return array<string, mixed>
     */
    private function withVisibility(array $destination, Collection $mastodonAccountIds): array
    {
        if (! $mastodonAccountIds->containsStrict(data_get($destination, 'social_account_id'))) {
            return $destination;
        }

        if (filled(data_get($destination, 'meta.visibility'))) {
            return $destination;
        }

        return [...$destination, 'meta' => [...(array) data_get($destination, 'meta', []), 'visibility' => self::PUBLIC]];
    }
};
