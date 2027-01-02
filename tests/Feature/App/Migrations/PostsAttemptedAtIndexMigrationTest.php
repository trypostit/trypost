<?php

declare(strict_types=1);

use App\Support\Social\DailyPostingLimit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

function attemptedAtIndexDefinition(): string
{
    if (DB::getDriverName() === 'mysql') {
        return (string) DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'posts')
            ->where('index_name', 'posts_social_account_id_attempted_at_index')
            ->whereNotNull('expression')
            ->value('expression');
    }

    return (string) DB::table('pg_indexes')
        ->where('tablename', 'posts')
        ->where('indexname', 'posts_social_account_id_attempted_at_index')
        ->value('indexdef');
}

function withoutQuotingOrSpaces(string $sql): string
{
    return Str::lower(Str::remove([' ', '`', '"', 'posts.'], $sql));
}

test('posts has the attempted-at index led by the channel', function (): void {
    expect(collect(Schema::getIndexes('posts'))->firstWhere('name', 'posts_social_account_id_attempted_at_index'))
        ->toMatchArray(['columns' => ['social_account_id']]);
});

test('the attempted-at index is built on the expression the daily count queries', function (): void {
    expect(withoutQuotingOrSpaces(attemptedAtIndexDefinition()))->toContain(withoutQuotingOrSpaces(DailyPostingLimit::ATTEMPTED_AT));
});
