<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->migration = require database_path('migrations/2026_12_16_212830_add_stored_data_expires_at_to_social_accounts_table.php');
});

afterEach(function (): void {
    if (! Schema::hasColumn('social_accounts', 'stored_data_expires_at')) {
        $this->migration->up();
    }
});

test('the deploy gives every youtube channel 9 days before its stored data expires, and no other channel a deadline', function (): void {
    $this->freezeSecond();
    $youtube = SocialAccount::factory()->youtube()->create();
    $instagram = SocialAccount::factory()->create(['platform' => Platform::Instagram]);
    $this->migration->down();

    $this->migration->up();

    expect($youtube->fresh()->stored_data_expires_at->equalTo(now()->addDays(9)))->toBeTrue()
        ->and($instagram->fresh()->stored_data_expires_at)->toBeNull();
});
