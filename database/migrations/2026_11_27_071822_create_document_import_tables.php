<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk');
            $table->string('file_path');
            $table->string('original_filename');
            $table->string('file_type', 8);
            $table->string('status');
            $table->unsignedInteger('generation')->default(1);
            $table->boolean('ai_allowed')->default(false);
            $table->string('parser_version');
            $table->string('template_version');
            $table->unsignedInteger('total_questions')->default(0);
            $table->unsignedInteger('parsed_questions')->default(0);
            $table->unsignedInteger('failed_questions')->default(0);
            $table->json('assets')->nullable();
            $table->json('warnings')->nullable();
            $table->text('error_summary')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
        });

        Schema::create('import_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('import_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('question_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('source_order');
            $table->unsignedInteger('version')->default(1);
            $table->json('raw_content');
            $table->json('parsed_payload');
            $table->string('answer_key_status');
            $table->string('status');
            $table->json('warnings');
            $table->json('errors');
            $table->timestamps();
            $table->unique(['import_batch_id', 'source_order']);
            $table->index(['import_batch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_items');
        Schema::dropIfExists('import_batches');
    }
};
