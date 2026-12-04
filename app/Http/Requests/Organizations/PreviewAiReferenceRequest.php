<?php

namespace App\Http\Requests\Organizations;

use App\Actions\Ai\ExtractAiReference;
use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class PreviewAiReferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [Question::class, $this->route('organization')]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'document' => ['bail', 'required', 'file', 'extensions:docx,pdf', 'max:'.(ExtractAiReference::MaxUploadMb * 1024)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'document.uploaded' => 'Berkas gagal diunggah. Periksa batas ukuran unggahan server.',
            'document.extensions' => 'Gunakan berkas DOCX atau PDF berisi teks.',
            'document.max' => 'Ukuran berkas maksimal '.ExtractAiReference::MaxUploadMb.' MB.',
        ];
    }
}
