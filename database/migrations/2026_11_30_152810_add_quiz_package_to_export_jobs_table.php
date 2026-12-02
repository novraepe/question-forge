<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('export_jobs', function (Blueprint $table): void {
            $table->json('quiz_settings')->nullable();
            $table->string('request_key', 32)->nullable();
            $table->unique(['organization_id', 'requested_by', 'request_key'], 'export_jobs_request_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('export_jobs', function (Blueprint $table): void {
            $table->dropUnique('export_jobs_request_key_unique');
            $table->dropColumn(['quiz_settings', 'request_key']);
        });
    }
};
