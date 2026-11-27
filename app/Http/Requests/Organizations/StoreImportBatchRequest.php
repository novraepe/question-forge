<?php

namespace App\Http\Requests\Organizations;

use App\Actions\DocumentImport\ExtractDocument;
use App\Actions\DocumentImport\InvalidImportDocument;
use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class StoreImportBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [Question::class, $this->route('organization')]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'document' => ['bail', 'required', 'file', 'extensions:rtf,docx', 'max:'.((int) config('document-import.max_upload_mb') * 1024)],
            'allow_ai' => ['sometimes', 'boolean'],
        ];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $file = $this->file('document');

            if ($validator->errors()->has('document') || ! $file instanceof UploadedFile) {
                return;
            }

            $type = strtolower($file->getClientOriginalExtension());
            $allowed = $type === 'rtf' ? ['text/rtf', 'application/rtf', 'text/richtext', 'text/plain'] : [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip',
                'application/x-zip-compressed', 'application/octet-stream',
            ];

            if (! in_array($file->getMimeType(), $allowed, true)) {
                $validator->errors()->add('document', 'Tipe berkas tidak sesuai dengan ekstensi RTF/DOCX.');

                return;
            }

            try {
                app(ExtractDocument::class)->extractor($type)->inspect($file->getPathname());
            } catch (InvalidImportDocument $error) {
                $validator->errors()->add('document', $error->getMessage());
            }
        }];
    }
}
