<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_tags', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('slug', 150);
            $table->timestamps();
            $table->unique(['organization_id', 'slug']);
            $table->unique(['organization_id', 'id']);
        });

        Schema::create('question_tag', function (Blueprint $table): void {
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('question_id');
            $table->foreignUlid('tag_id');
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['question_id', 'tag_id']);
            $table->foreign(['organization_id', 'question_id'])
                ->references(['organization_id', 'id'])->on('questions')->cascadeOnDelete();
            $table->foreign(['organization_id', 'tag_id'])
                ->references(['organization_id', 'id'])->on('question_tags')->restrictOnDelete();
        });

        Schema::create('question_shares', function (Blueprint $table): void {
            $table->foreignUlid('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['question_id', 'user_id']);
        });

        Schema::create('question_revisions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_summary');
            $table->string('previous_status')->nullable();
            $table->string('status');
            $table->text('comment')->nullable();
            $table->timestamp('created_at');
            $table->unique(['question_id', 'version']);
        });

        Schema::create('review_tasks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['question_id', 'status']);
            $table->index(['assigned_to', 'status']);
        });

        Schema::create('review_comments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('review_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at');
            $table->index(['review_task_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_comments');
        Schema::dropIfExists('review_tasks');
        Schema::dropIfExists('question_revisions');
        Schema::dropIfExists('question_shares');
        Schema::dropIfExists('question_tag');
        Schema::dropIfExists('question_tags');
    }
};
