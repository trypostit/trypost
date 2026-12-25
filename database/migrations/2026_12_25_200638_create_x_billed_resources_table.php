<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('x_billed_resources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wallet_id')->constrained()->cascadeOnDelete();
            $table->string('resource_type');
            $table->string('resource_id');
            $table->date('billed_on')->index();

            $table->unique(['wallet_id', 'resource_type', 'resource_id', 'billed_on'], 'x_billed_resources_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('x_billed_resources');
    }
};
