<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->uuid('creation_request_id')->nullable();
            $table->unique(['account_id', 'user_id', 'creation_request_id'], 'workspaces_creation_request_unique');
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropUnique('workspaces_creation_request_unique');
            $table->dropColumn('creation_request_id');
        });
    }
};
