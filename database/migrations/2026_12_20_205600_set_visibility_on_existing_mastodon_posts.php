<?php

declare(strict_types=1);

use App\Enums\Mastodon\Visibility;
use App\Enums\Post\Origin;
use App\Enums\SocialAccount\Platform;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->setOnPosts();
        $this->setOnRepurposeDestinations();
    }

    public function down(): void {}

    private function setOnPosts(): void
    {
        DB::table('posts')
            ->where('platform', Platform::Mastodon->value)
            ->select(['id', 'meta', 'origin'])
            ->chunkById(500, function (Collection $posts): void {
                foreach ($posts as $post) {
                    $meta = (array) json_decode((string) $post->meta, true);

                    if ($this->hasVisibility($meta)) {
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

    private function hasVisibility(array $meta): bool
    {
        return filled(Visibility::tryFrom((string) data_get($meta, 'visibility')));
    }

    private function visibilityFor(object $post): ?string
    {
        if ($post->origin !== Origin::Network->value) {
            return Visibility::Public->value;
        }

        $providerMetadata = DB::table('analytics_publications')->where('post_id', $post->id)->value('provider_metadata');

        return Visibility::tryFrom((string) data_get(json_decode((string) $providerMetadata, true), 'visibility'))?->value;
    }

    private function setOnRepurposeDestinations(): void
    {
        $mastodonAccountIds = DB::table('social_accounts')->where('platform', Platform::Mastodon->value)->pluck('id');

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

        if ($this->hasVisibility((array) data_get($destination, 'meta', []))) {
            return $destination;
        }

        return [...$destination, 'meta' => [...(array) data_get($destination, 'meta', []), 'visibility' => Visibility::Public->value]];
    }
};
