<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->index('refunds_id');
            $table->index(['type', 'settled_at', 'created_at']);
            $table->index(['operation', 'created_at']);
        });
    }

    /** MySQL refuses to drop the index backing a foreign key, so the key is dropped around it. */
    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropIndex(['operation', 'created_at']);
            $table->dropIndex(['type', 'settled_at', 'created_at']);
            $table->dropForeign(['refunds_id']);
            $table->dropIndex(['refunds_id']);
        });

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->foreign('refunds_id')->references('id')->on('wallet_transactions')->cascadeOnDelete();
        });
    }
};
