<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reelforge_jobs', function (Blueprint $table) {
            $table->string('reference_url', 1000)->nullable()->after('custom_prompt');
            $table->string('reference_path')->nullable()->after('reference_url');
            $table->longText('reference_transcript')->nullable()->after('reference_path');
        });
    }

    public function down(): void
    {
        Schema::table('reelforge_jobs', function (Blueprint $table) {
            $table->dropColumn(['reference_url', 'reference_path', 'reference_transcript']);
        });
    }
};
