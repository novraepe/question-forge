<?php

namespace App\Http\Requests\Organizations;

use App\Actions\MoodleExport\ManageMoodleExports;
use App\Models\ExportJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreMoodleQuizPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [ExportJob::class, $this->route('organization')]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'request_key' => ['required', 'regex:/\A[0-9a-f]{32}\z/'],
            'course_id' => ['required', 'integer', 'between:1,2147483647'],
            'title' => ['required', 'string', 'max:255'],
            'maximum_grade' => ['required', 'numeric', 'decimal:0,5', 'between:0.00001,99999'],
            'question_ids' => ['required', 'array', 'list', 'min:1', 'max:'.ManageMoodleExports::MaxQuestions],
            'question_ids.*' => ['required', 'ulid', 'distinct:ignore_case'],
            'question_versions' => ['required', 'array', 'list', 'min:1', 'max:'.ManageMoodleExports::MaxQuestions],
            'question_versions.*' => ['required', 'integer', 'min:1'],
            'question_marks' => ['sometimes', 'array', 'list', 'size:'.count($this->array('question_ids'))],
            'question_marks.*' => ['required', 'numeric', 'decimal:0,5', 'between:0.00001,99999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'question_marks.size' => 'Isi satu bobot untuk setiap soal yang dipilih.',
            'question_marks.*.required' => 'Bobot soal wajib diisi.',
            'question_marks.*.numeric' => 'Bobot soal harus berupa angka.',
            'question_marks.*.decimal' => 'Bobot soal boleh memiliki hingga lima angka desimal.',
            'question_marks.*.between' => 'Bobot soal harus antara 0,00001 dan 99.999.',
        ];
    }
}
