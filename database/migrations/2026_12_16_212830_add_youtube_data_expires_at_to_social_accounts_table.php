<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->timestamp('youtube_data_expires_at')->nullable()->index();
            $table->timestamp('youtube_verified_at')->nullable()->index();
        });

        DB::table('social_accounts')
            ->where('platform', Platform::YouTube->value)
            ->update(['youtube_data_expires_at' => now()->addDays(29)]);
    }

    public function down(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dropIndex(['youtube_data_expires_at']);
            $table->dropIndex(['youtube_verified_at']);
            $table->dropColumn(['youtube_data_expires_at', 'youtube_verified_at']);
        });
    }
};
