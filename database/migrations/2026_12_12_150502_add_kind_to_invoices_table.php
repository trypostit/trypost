<?php

declare(strict_types=1);

use App\Enums\Invoice\Kind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('kind')->default(Kind::Subscription->value)->after('status');
            $table->index(['account_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex(['account_id', 'paid_at']);
            $table->dropColumn('kind');
        });
    }
};
