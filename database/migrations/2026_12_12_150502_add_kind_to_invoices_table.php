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

    /** MySQL refuses to drop the only index backing the account_id foreign key, so one is kept in its place. */
    public function down(): void
    {
        $hasAccountIndex = Schema::hasIndex('invoices', ['account_id']);

        Schema::table('invoices', function (Blueprint $table) use ($hasAccountIndex): void {
            if (! $hasAccountIndex) {
                $table->index('account_id');
            }

            $table->dropIndex(['account_id', 'paid_at']);
            $table->dropColumn('kind');
        });
    }
};
