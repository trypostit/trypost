<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_messages', function (Blueprint $table): void {
            $table->timestamp('delivery_attempted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inbox_messages', function (Blueprint $table): void {
            $table->dropColumn('delivery_attempted_at');
        });
    }
};
