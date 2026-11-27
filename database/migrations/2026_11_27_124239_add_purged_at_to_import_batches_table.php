<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table): void {
            $table->timestamp('purged_at')->nullable();
            $table->index(['purged_at', 'status', 'updated_at'], 'import_batches_retention_index');
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table): void {
            $table->dropIndex('import_batches_retention_index');
            $table->dropColumn('purged_at');
        });
    }
};
