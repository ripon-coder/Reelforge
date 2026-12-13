<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reelforge_jobs', function (Blueprint $table) {
            $table->string('voiceover_path')->nullable()->after('outline_approved');
            $table->string('captions_path')->nullable()->after('voiceover_path');
            $table->float('voiceover_seconds')->nullable()->after('captions_path');
        });
    }

    public function down(): void
    {
        Schema::table('reelforge_jobs', function (Blueprint $table) {
            $table->dropColumn(['voiceover_path', 'captions_path', 'voiceover_seconds']);
        });
    }
};
