<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('ai_settings')->insert(['section' => 'assistant_catalog']);
    }

    public function down(): void
    {
        DB::table('ai_settings')->where('section', 'assistant_catalog')->delete();
    }
};
