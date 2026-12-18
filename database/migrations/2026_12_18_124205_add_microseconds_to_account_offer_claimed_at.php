<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_offer', function (Blueprint $table) {
            $table->timestamp('claimed_at', 6)->change();
        });
    }

    public function down(): void
    {
        Schema::table('account_offer', function (Blueprint $table) {
            $table->timestamp('claimed_at')->change();
        });
    }
};
