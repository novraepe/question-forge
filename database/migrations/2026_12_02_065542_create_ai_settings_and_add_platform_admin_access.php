<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_platform_admin')->default(false);
        });

        Schema::create('ai_settings', function (Blueprint $table): void {
            $table->string('section', 32)->primary();
            $table->longText('overrides')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('ai_settings')->insert([
            ['section' => 'assistant'],
            ['section' => 'document_import'],
        ]);

        Schema::table('import_batches', function (Blueprint $table): void {
            $table->string('ai_destination', 64)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table): void {
            $table->dropColumn('ai_destination');
        });
        Schema::dropIfExists('ai_settings');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_platform_admin');
        });
    }
};
