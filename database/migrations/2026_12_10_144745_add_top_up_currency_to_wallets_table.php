<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table): void {
            $table->string('auto_top_up_currency', 3)->nullable()->after('auto_top_up_payment_method_id');
            $table->json('auto_top_up_pending_charge')->nullable()->after('auto_top_up_pending_amount_micros');
        });
    }

    public function down(): void
    {
        Schema::table('wallets', function (Blueprint $table): void {
            $table->dropColumn(['auto_top_up_currency', 'auto_top_up_pending_charge']);
        });
    }
};
