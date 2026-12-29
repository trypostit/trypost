<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_accounts', function (Blueprint $table): void {
            $table->timestamp('x_inbox_enabled_at')->nullable();
            $table->unsignedInteger('x_inbox_switch_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('social_accounts', function (Blueprint $table): void {
            $table->dropColumn(['x_inbox_enabled_at', 'x_inbox_switch_version']);
        });
    }
};
