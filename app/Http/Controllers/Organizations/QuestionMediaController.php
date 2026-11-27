<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\PrivateStorage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreQuestionMediaRequest;
use App\Models\Organization;
use App\Models\QuestionMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class QuestionMediaController extends Controller
{
    public function store(StoreQuestionMediaRequest $request, Organization $organization): JsonResponse
    {
        $image = $request->file('image');
        abort_unless($image instanceof UploadedFile, 422);

        $diskName = PrivateStorage::diskName(config('filesystems.question_media_disk', 'local'));
        if ($diskName === null) {
            throw ValidationException::withMessages(['image' => 'Penyimpanan privat gambar belum dikonfigurasi. Hubungi administrator.']);
        }

        $disk = Storage::disk($diskName);
        $checksum = hash_file('sha256', $image->getPathname());
        $mime = $image->getMimeType();
        $size = $image->getSize();

        if ($checksum === false || $mime === null || $size === false) {
            throw ValidationException::withMessages(['image' => 'Gambar gagal dibaca.']);
        }

        $path = $disk->putFile('question-media/'.$organization->id, $image, ['visibility' => 'private']);

        if ($path === false) {
            throw ValidationException::withMessages(['image' => 'Gambar gagal disimpan. Coba lagi.']);
        }

        try {
            $name = mb_substr(basename(str_replace('\\', '/', $image->getClientOriginalName())), 0, 255);
            $media = $organization->questionMedia()->create([
                'uploaded_by' => $request->user()->id,
                'disk' => $diskName,
                'path' => $path,
                'original_name' => $name,
                'mime_type' => $mime,
                'size_bytes' => $size,
                'checksum' => $checksum,
            ]);
        } catch (Throwable $error) {
            $disk->delete($path);

            throw $error;
        }

        return response()->json([
            'id' => $media->id,
            'url' => route('organizations.question-media.show', [$organization, $media], absolute: false),
            'alt' => $media->original_name,
        ], 201);
    }

    public function show(Request $request, Organization $organization, QuestionMedia $questionMedia): StreamedResponse
    {
        if ($questionMedia->question_id === null) {
            abort_unless($questionMedia->availableFor(null, $request->user()), 404);
        } else {
            Gate::authorize('view', $questionMedia->question);
        }

        $disk = Storage::disk($questionMedia->disk);
        abort_unless($disk->exists($questionMedia->path), 404);

        return $disk->response($questionMedia->path, basename($questionMedia->path), [
            'Content-Type' => $questionMedia->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
