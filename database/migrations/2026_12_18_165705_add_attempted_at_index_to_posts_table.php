<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    private const string INDEX = 'posts_social_account_id_attempted_at_index';

    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->rawIndex('social_account_id, (coalesce(submitted_at, published_at, publication_updated_at))', self::INDEX)->online();
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
        });
    }
};
