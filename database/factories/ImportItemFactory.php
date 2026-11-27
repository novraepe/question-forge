<?php

namespace Database\Factories;

use App\Models\ImportBatch;
use App\Models\ImportItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportItem>
 */
class ImportItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'import_batch_id' => ImportBatch::factory(),
            'source_order' => 1,
            'status' => 'invalid',
            'raw_content' => ['text' => 'Pertanyaan tanpa tipe.'],
            'parsed_payload' => ['content_json' => ['type' => 'doc', 'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Pertanyaan tanpa tipe.']]],
            ]]],
            'answer_key_status' => 'missing',
            'warnings' => ['Tipe soal belum diketahui.'],
            'errors' => ['question_type' => 'Pilih tipe soal.'],
        ];
    }
}
