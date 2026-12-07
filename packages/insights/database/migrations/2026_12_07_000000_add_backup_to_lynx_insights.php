<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use LynxCms\Insights\InsightsTables;

/**
 * The database backup made before an insight's latest approval: pending while it is made, then the
 * backup's reference, or the error when it failed. Null when the approval made no backup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(InsightsTables::INSIGHTS, function (Blueprint $table): void {
            $table->json('backup')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(InsightsTables::INSIGHTS, function (Blueprint $table): void {
            $table->dropColumn('backup');
        });
    }
};
