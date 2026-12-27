<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_sync_states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('social_account_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->string('cursor', 512)->nullable();
            $table->timestamp('backfilled_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('next_sync_at')->nullable();
            $table->timestamp('webhook_subscribed_at')->nullable();
            $table->timestamp('last_webhook_at')->nullable();
            $table->string('last_error')->nullable();
            $table->string('error_category', 32)->nullable();
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->timestamps();

            $table->unique(['social_account_id', 'kind']);
            $table->index('next_sync_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_sync_states');
    }
};
