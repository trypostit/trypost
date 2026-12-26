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
        Schema::table('social_accounts', function (Blueprint $table): void {
            $table->timestamp('stored_data_expires_at')->nullable()->index();
        });

        DB::table('social_accounts')
            ->where('platform', Platform::YouTube->value)
            ->update(['stored_data_expires_at' => now()->addDays(9)]);
    }

    public function down(): void
    {
        Schema::table('social_accounts', function (Blueprint $table): void {
            $table->dropIndex(['stored_data_expires_at']);
            $table->dropColumn('stored_data_expires_at');
        });
    }
};
