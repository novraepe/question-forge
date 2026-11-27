<?php

namespace App\Models;

use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property array<string, mixed>|null $settings */
#[Fillable(['name', 'slug', 'status', 'settings'])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    /** @return HasMany<OrganizationUser, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationUser::class);
    }

    /** @return HasMany<AcademicYear, $this> */
    public function academicYears(): HasMany
    {
        return $this->hasMany(AcademicYear::class);
    }

    /** @return HasMany<Subject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    /** @return HasMany<QuestionCategory, $this> */
    public function categories(): HasMany
    {
        return $this->hasMany(QuestionCategory::class);
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    /** @return HasMany<QuestionMedia, $this> */
    public function questionMedia(): HasMany
    {
        return $this->hasMany(QuestionMedia::class);
    }

    /** @return HasMany<QuestionTag, $this> */
    public function tags(): HasMany
    {
        return $this->hasMany(QuestionTag::class);
    }

    /** @return HasMany<ImportBatch, $this> */
    public function imports(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }

    /** @return HasMany<AiJob, $this> */
    public function aiJobs(): HasMany
    {
        return $this->hasMany(AiJob::class);
    }

    /** @return HasMany<ExportJob, $this> */
    public function exportJobs(): HasMany
    {
        return $this->hasMany(ExportJob::class);
    }

    public function requiresQuestionReview(): bool
    {
        return ($this->settings['review_required'] ?? true) !== false;
    }

    public function allowsImportAi(): bool
    {
        return ($this->settings['allow_import_ai'] ?? false) === true;
    }

    public function roleOf(User $user): ?OrganizationRole
    {
        if ($this->status !== 'active') {
            return null;
        }

        return $this->memberships()->whereBelongsTo($user)->first()?->role;
    }
}
