<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reelforge_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('video_type', 20); // reel, short, tiktok, long
            $table->string('format', 20)->default('9:16');
            $table->string('stage', 30)->default('script'); // script, assets, render, upload
            $table->string('status', 30)->default('queued'); // queued, running, awaiting_review, needs_revision, failed, done
            $table->unsignedInteger('revision')->default(1);
            $table->string('locked_by')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->json('metadata')->nullable();
            $table->boolean('outline_approved')->default(false);
            $table->timestamps();

            $table->index(['stage', 'status']);
            $table->index(['status', 'lease_expires_at']);
        });

        Schema::create('job_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('reelforge_jobs')->cascadeOnDelete();
            $table->string('platform', 30); // reel, short, tiktok, long
            $table->string('status', 30)->default('pending'); // pending, exported, uploaded, published, failed
            $table->string('external_id')->nullable();
            $table->text('caption')->nullable();
            $table->json('hashtags')->nullable();
            $table->string('exported_path')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['job_id', 'platform']);
        });

        Schema::create('chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('reelforge_jobs')->cascadeOnDelete();
            $table->string('chapter_key', 64)->nullable();
            $table->unsignedInteger('position');
            $table->string('title');
            $table->text('summary')->nullable();
            $table->boolean('approved')->default(false);
            $table->timestamps();

            $table->index(['job_id', 'position']);
        });

        Schema::create('scenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('reelforge_jobs')->cascadeOnDelete();
            $table->foreignId('chapter_id')->nullable()->constrained('chapters')->nullOnDelete();
            $table->string('scene_key', 64);
            $table->unsignedInteger('position');
            $table->text('narration');
            $table->text('prompt');
            $table->string('hash', 40);
            $table->boolean('approved')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->string('audio_path')->nullable();
            $table->string('image_path')->nullable();
            $table->float('duration_seconds')->nullable();
            $table->timestamps();

            $table->unique(['job_id', 'scene_key']);
            $table->index(['job_id', 'position']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('reelforge_jobs')->cascadeOnDelete();
            $table->foreignId('scene_id')->nullable()->constrained('scenes')->cascadeOnDelete();
            $table->text('text');
            $table->boolean('resolved')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->index(['job_id', 'resolved']);
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('reelforge_jobs')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('actor', 64);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['job_id', 'created_at']);
        });

        Schema::create('ideas', function (Blueprint $table) {
            $table->id();
            $table->string('topic');
            $table->string('video_type', 20)->default('short');
            $table->integer('score')->default(0);
            $table->string('status', 30)->default('backlog'); // backlog, promoted, archived
            $table->foreignId('job_id')->nullable()->constrained('reelforge_jobs')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('reelforge_jobs')->cascadeOnDelete();
            $table->string('youtube_id');
            $table->unsignedBigInteger('views')->default(0);
            $table->float('avg_view_duration')->default(0);
            $table->timestamp('fetched_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stats');
        Schema::dropIfExists('ideas');
        Schema::dropIfExists('events');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('scenes');
        Schema::dropIfExists('chapters');
        Schema::dropIfExists('job_targets');
        Schema::dropIfExists('reelforge_jobs');
    }
};
