<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_jobs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('question_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('source_version')->nullable();
            $table->uuid('idempotency_key');
            $table->string('task', 20);
            $table->string('provider', 24);
            $table->string('model');
            $table->string('prompt_version', 24);
            $table->longText('input_payload')->nullable();
            $table->longText('output_payload')->nullable();
            $table->json('accepted')->nullable();
            $table->string('status', 24);
            $table->unsignedBigInteger('input_tokens')->nullable();
            $table->unsignedBigInteger('output_tokens')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('error_code', 40)->nullable();
            $table->string('error_message')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'idempotency_key']);
            $table->index(['organization_id', 'created_at']);
            $table->index(['organization_id', 'user_id', 'created_at']);
            $table->index('finished_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_jobs');
    }
};
