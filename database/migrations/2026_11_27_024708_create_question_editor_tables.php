<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->unique(['organization_id', 'id']);
        });

        Schema::create('questions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('subject_id')->nullable();
            $table->foreignUlid('category_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('question_type');
            $table->longText('question_text');
            $table->json('content_json');
            $table->json('config_json');
            $table->longText('general_feedback')->nullable();
            $table->json('general_feedback_json')->nullable();
            $table->decimal('default_mark', 10, 5);
            $table->decimal('penalty', 10, 5);
            $table->string('difficulty')->nullable();
            $table->string('bloom_level')->nullable();
            $table->string('status')->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['organization_id', 'status', 'updated_at']);
            $table->index(['organization_id', 'created_by', 'status', 'updated_at']);
            $table->foreign(['organization_id', 'subject_id'])
                ->references(['organization_id', 'id'])->on('subjects')->restrictOnDelete();
            $table->foreign(['organization_id', 'category_id'])
                ->references(['organization_id', 'id'])->on('question_categories')->restrictOnDelete();
            $table->unique(['organization_id', 'id']);
        });

        Schema::create('question_answers', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('question_id')->constrained()->cascadeOnDelete();
            $table->longText('answer_text');
            $table->json('answer_json')->nullable();
            $table->decimal('fraction', 10, 5);
            $table->longText('feedback')->nullable();
            $table->json('feedback_json')->nullable();
            $table->unsignedInteger('sort_order');
            $table->timestamps();

            $table->unique(['question_id', 'sort_order']);
        });

        Schema::create('question_media', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('question_id')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum', 64);
            $table->timestamps();

            $table->index(['question_id', 'created_at']);
            $table->foreign(['organization_id', 'question_id'])
                ->references(['organization_id', 'id'])->on('questions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_media');
        Schema::dropIfExists('question_answers');
        Schema::dropIfExists('questions');

        Schema::table('subjects', function (Blueprint $table): void {
            $table->dropUnique(['organization_id', 'id']);
        });
    }
};
