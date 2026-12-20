<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PUBLIC = 'public';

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
            ->select(['id', 'meta'])
            ->chunkById(500, function (Collection $posts): void {
                foreach ($posts as $post) {
                    $meta = (array) json_decode((string) $post->meta, true);

                    if (filled(data_get($meta, 'visibility'))) {
                        continue;
                    }

                    DB::table('posts')->where('id', $post->id)->update(['meta' => json_encode([...$meta, 'visibility' => self::PUBLIC])]);
                }
            });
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
