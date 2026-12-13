<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateAssets;
use App\Jobs\RenderVideo;
use App\Jobs\UploadVideo;
use App\Models\Chapter;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Job;
use App\Models\JobTarget;
use App\Models\Scene;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class JobController extends Controller
{
    public function index(Request $request): View
    {
        $query = Job::query()
            ->with('targets')
            ->orderByRaw("CASE WHEN status = 'awaiting_review' THEN 0 WHEN status = 'failed' THEN 1 ELSE 2 END")
            ->orderByDesc('updated_at');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->query('type')) {
            $query->where('video_type', $type);
        }
        if ($q = trim((string) $request->query('q'))) {
            $query->where('title', 'like', '%' . $q . '%');
        }

        return view('jobs.index', [
            'jobs' => $query->get(),
            'totalJobs' => Job::count(),
            'formats' => config('formats'),
            'filters' => ['status' => $status, 'type' => $type, 'q' => $q],
        ]);
    }

    public function saveReference(Request $request, Job $job, \App\Services\ReferenceService $reference): RedirectResponse
    {
        $request->validate([
            'reference_url' => ['nullable', 'url', 'max:1000'],
            'reference_transcript' => ['nullable', 'string', 'max:40000'],
            'video' => ['nullable', 'file', 'max:512000', 'mimes:mp4,mov,webm,mkv,m4v,avi'],
        ]);

        $job->update([
            'reference_url' => $request->input('reference_url') ?: null,
            'reference_transcript' => $request->input('reference_transcript') ?: null,
        ]);

        if ($request->hasFile('video')) {
            $reference->storeVideo($job, $request->file('video'));
        }

        Event::create([
            'job_id' => $job->id,
            'from_status' => $job->status,
            'to_status' => $job->status,
            'actor' => 'user',
            'note' => 'Reference updated',
        ]);

        return redirect()->route('jobs.show', $job)->with('success', 'Reference saved. Use Send back to agent so it studies the reference.');
    }

    public function transcribeReference(Job $job, \App\Services\ReferenceService $reference): RedirectResponse
    {
        try {
            $text = $reference->transcribe($job);
        } catch (\Throwable $e) {
            return redirect()->route('jobs.show', $job)->with('error', 'Reference transcription failed: ' . $e->getMessage());
        }

        return redirect()->route('jobs.show', $job)->with('success', 'Reference transcribed (' . str_word_count($text) . ' words).');
    }

    public function removeReferenceVideo(Job $job, \App\Services\ReferenceService $reference): RedirectResponse
    {
        $reference->removeVideo($job);

        return redirect()->route('jobs.show', $job)->with('success', 'Reference video removed.');
    }

    public function updatePrompt(Request $request, Job $job): RedirectResponse
    {
        $validated = $request->validate(['custom_prompt' => ['nullable', 'string', 'max:5000']]);
        $job->update(['custom_prompt' => $validated['custom_prompt'] ?? null]);

        Event::create([
            'job_id' => $job->id,
            'from_status' => $job->status,
            'to_status' => $job->status,
            'actor' => 'user',
            'note' => 'Custom prompt updated',
        ]);

        return redirect()->route('jobs.show', $job)->with('success', 'Custom prompt saved. Send the job back (or create a revision) so the agent applies it.');
    }

    public function destroy(Job $job): RedirectResponse
    {
        if ($job->status === Job::STATUS_RUNNING) {
            return redirect()->route('jobs.show', $job)->with('error', 'Cannot delete a running job. Wait for it to finish or for its lease to expire.');
        }

        $dir = $job->storageDir();
        $job->delete();
        \Illuminate\Support\Facades\File::deleteDirectory($dir);

        return redirect()->route('jobs.index')->with('success', "Job #{$job->id} deleted.");
    }

    public function duplicate(Job $job): RedirectResponse
    {
        $copy = DB::transaction(function () use ($job) {
            $copy = Job::create([
                'title' => $job->title . ' (copy)',
                'custom_prompt' => $job->custom_prompt,
                'reference_url' => $job->reference_url,
                'reference_transcript' => $job->reference_transcript,
                'video_type' => $job->video_type,
                'format' => $job->format,
                'stage' => Job::STAGE_SCRIPT,
                'status' => $job->scenes()->exists() ? Job::STATUS_AWAITING_REVIEW : Job::STATUS_QUEUED,
                'metadata' => $job->metadata,
                'outline_approved' => $job->outline_approved,
            ]);

            foreach ($job->targets as $t) {
                JobTarget::create([
                    'job_id' => $copy->id,
                    'platform' => $t->platform,
                    'caption' => $t->caption,
                    'hashtags' => $t->hashtags,
                ]);
            }

            foreach ($job->chapters()->with('scenes')->get() as $ch) {
                $newCh = Chapter::create([
                    'job_id' => $copy->id,
                    'chapter_key' => $ch->chapter_key,
                    'position' => $ch->position,
                    'title' => $ch->title,
                    'summary' => $ch->summary,
                ]);
                foreach ($ch->scenes as $s) {
                    Scene::create([
                        'job_id' => $copy->id,
                        'chapter_id' => $newCh->id,
                        'scene_key' => $s->scene_key,
                        'position' => $s->position,
                        'narration' => $s->narration,
                        'prompt' => $s->prompt,
                        'hash' => $s->hash,
                    ]);
                }
            }

            Event::create([
                'job_id' => $copy->id,
                'from_status' => null,
                'to_status' => $copy->status,
                'actor' => 'user',
                'note' => "Duplicated from job #{$job->id}",
            ]);

            return $copy;
        });

        return redirect()->route('jobs.show', $copy)->with('success', "Duplicated as Job #{$copy->id}.");
    }

    public function uploadVoiceover(Request $request, Job $job, \App\Services\VoiceoverService $voiceover): RedirectResponse
    {
        if ($job->status === Job::STATUS_RUNNING) {
            return redirect()->route('jobs.show', $job)->with('error', 'Job is running; try again when it finishes.');
        }

        $request->validate([
            'audio' => ['required', 'file', 'max:204800', 'mimes:mp3,wav,m4a,aac,ogg,oga,webm,flac,mp4'],
            'srt' => ['nullable', 'file', 'max:4096', 'extensions:srt,txt'],
        ]);

        try {
            $r = $voiceover->attach($job, $request->file('audio'), $request->file('srt'));
        } catch (\Throwable $e) {
            return redirect()->route('jobs.show', $job)->with('error', 'Voiceover failed: ' . $e->getMessage());
        }

        Event::create([
            'job_id' => $job->id,
            'from_status' => $job->status,
            'to_status' => $job->status,
            'actor' => 'user',
            'note' => "Voiceover uploaded; captions via {$r['driver']} ({$r['cues']} cues, {$r['duration']}s)",
        ]);

        return redirect()->route('jobs.show', $job)->with('success', "Voiceover attached. captions.srt generated ({$r['cues']} cues, {$r['scenes_timed']} scenes timed, method: {$r['driver']}).");
    }

    public function removeVoiceover(Job $job, \App\Services\VoiceoverService $voiceover): RedirectResponse
    {
        abort_if($job->status === Job::STATUS_RUNNING, 409);
        $voiceover->remove($job);

        return redirect()->route('jobs.show', $job)->with('success', 'Voiceover removed.');
    }

    public function captions(Job $job)
    {
        if ($job->captions_path && is_file($job->storageDir($job->captions_path))) {
            return response()->download($job->storageDir($job->captions_path), "job-{$job->id}.srt", ['Content-Type' => 'application/x-subrip; charset=utf-8']);
        }

        $scenes = $job->scenes()->get();
        abort_if($scenes->isEmpty(), 404);

        $fmt = function (float $s): string {
            $ms = (int) round($s * 1000);

            return sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3600000), intdiv($ms % 3600000, 60000), intdiv($ms % 60000, 1000), $ms % 1000);
        };

        $t = 0.0;
        $out = '';
        foreach ($scenes->values() as $i => $scene) {
            $d = (float) ($scene->duration_seconds ?: max(1.5, str_word_count($scene->narration) / 2.5));
            $out .= ($i + 1) . "\n" . $fmt($t) . ' --> ' . $fmt($t + $d) . "\n" . trim($scene->narration) . "\n\n";
            $t += $d;
        }

        return response($out, 200, [
            'Content-Type' => 'application/x-subrip; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"job-{$job->id}.srt\"",
        ]);
    }

    public function poll(): JsonResponse
    {
        $jobs = Job::query()
            ->with('targets')
            ->orderByRaw("CASE WHEN status = 'awaiting_review' THEN 0 WHEN status = 'failed' THEN 1 ELSE 2 END")
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (Job $job) => [
                'id' => $job->id,
                'title' => $job->title,
                'video_type' => $job->video_type,
                'stage' => $job->stage,
                'status' => $job->status,
                'revision' => $job->revision,
                'updated_at' => $job->updated_at?->diffForHumans(),
                'url' => route('jobs.show', $job),
            ]);

        return response()->json(['jobs' => $jobs]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'custom_prompt' => ['nullable', 'string', 'max:5000'],
            'video_type' => ['required', 'in:reel,short,tiktok,long'],
            'targets' => ['nullable', 'array'],
            'targets.*' => ['in:reel,short,tiktok,long'],
            'express' => ['nullable', 'boolean'],
        ]);

        $preset = config("formats.{$validated['video_type']}");
        $targets = $validated['targets'] ?? [$validated['video_type']];
        $express = $request->boolean('express') && $validated['video_type'] !== 'long';

        $job = DB::transaction(function () use ($validated, $preset, $targets, $express) {
            $job = Job::create([
                'title' => $validated['title'],
                'custom_prompt' => $validated['custom_prompt'] ?? null,
                'video_type' => $validated['video_type'],
                'format' => $preset['ratio'],
                'stage' => Job::STAGE_SCRIPT,
                'status' => Job::STATUS_QUEUED,
                'revision' => 1,
                'express' => $express,
            ]);

            foreach (array_unique($targets) as $platform) {
                JobTarget::create([
                    'job_id' => $job->id,
                    'platform' => $platform,
                    'status' => JobTarget::STATUS_PENDING,
                ]);
            }

            Event::create([
                'job_id' => $job->id,
                'from_status' => null,
                'to_status' => Job::STATUS_QUEUED,
                'actor' => 'user',
                'note' => 'Job created',
            ]);

            return $job;
        });

        return redirect()->route('jobs.show', $job)->with('success', "Job #{$job->id} created and queued for script.");
    }

    public function show(Job $job): View
    {
        $job->load([
            'targets',
            'chapters.scenes.comments',
            'scenes.comments',
            'comments' => fn ($q) => $q->whereNull('scene_id'),
            'events',
        ]);

        return view('jobs.show', [
            'job' => $job,
            'preset' => $job->formatPreset(),
        ]);
    }

    public function approve(Job $job): RedirectResponse
    {
        try {
            $job->approve('user');
            $this->dispatchStageWorker($job);
        } catch (DomainException $e) {
            return redirect()->route('jobs.show', $job)->with('error', $e->getMessage());
        }

        return redirect()->route('jobs.show', $job)
            ->with('success', "Approved! Job moved to '{$job->stage}' stage ({$job->status}).");
    }

    public function toggleExpress(Job $job): RedirectResponse
    {
        if ($job->video_type === 'long') {
            return redirect()->route('jobs.show', $job)->with('error', 'Express mode is only available for short-form videos.');
        }

        $job->update(['express' => ! $job->express]);

        if ($job->express) {
            $canAutoAdvance = config('reelforge.image.driver') !== 'agent'
                || $job->scenes()->whereNull('image_path')->doesntExist();
            if ($canAutoAdvance) {
                $job->maybeAutoApprove();
            }
        }

        return redirect()->route('jobs.show', $job)
            ->with('success', $job->express ? 'Express mode enabled (stops only at final video review).' : 'Express mode disabled (manual review after each stage).');
    }

    public function sendBack(Request $request, Job $job): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            if (! empty($validated['note'])) {
                Comment::create([
                    'job_id' => $job->id,
                    'scene_id' => null,
                    'text' => $validated['note'],
                    'resolved' => false,
                    'revision' => $job->revision,
                ]);
            }

            $job->sendBack('user', $validated['note'] ?? null);
        } catch (DomainException $e) {
            return redirect()->route('jobs.show', $job)->with('error', $e->getMessage());
        }

        return redirect()->route('jobs.show', $job)
            ->with('success', 'Job sent back for revision.');
    }

    public function retry(Job $job): RedirectResponse
    {
        try {
            $job->retry('user');
            $this->dispatchStageWorker($job);
        } catch (DomainException $e) {
            return redirect()->route('jobs.show', $job)->with('error', $e->getMessage());
        }

        return redirect()->route('jobs.show', $job)
            ->with('success', "Job re-queued for '{$job->stage}' stage.");
    }

    public function addComment(Request $request, Job $job, Scene $scene): RedirectResponse|JsonResponse
    {
        abort_if($scene->job_id !== $job->id, 404);

        $validated = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
        ]);

        $comment = Comment::create([
            'job_id' => $job->id,
            'scene_id' => $scene->id,
            'text' => $validated['text'],
            'resolved' => false,
            'revision' => $job->revision,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['comment' => $comment], 201);
        }

        return redirect()->route('jobs.show', $job)->with('success', "Comment added to {$scene->scene_key}.");
    }

    public function toggleSceneApproval(Request $request, Job $job, Scene $scene): RedirectResponse|JsonResponse
    {
        abort_if($scene->job_id !== $job->id, 404);

        $scene->update(['approved' => ! $scene->approved]);

        if ($request->wantsJson()) {
            return response()->json(['approved' => $scene->approved]);
        }

        return redirect()->route('jobs.show', $job);
    }

    public function updateScene(Request $request, Job $job, Scene $scene): RedirectResponse|JsonResponse
    {
        abort_if($scene->job_id !== $job->id, 404);

        $validated = $request->validate([
            'narration' => ['required', 'string', 'max:5000'],
            'prompt' => ['required', 'string', 'max:5000'],
        ]);

        $narration = trim($validated['narration']);
        $prompt = trim($validated['prompt']);
        $narrationChanged = trim((string) $scene->narration) !== $narration;
        $promptChanged = trim((string) $scene->prompt) !== $prompt;
        $newHash = Scene::computeHash($narration, $prompt);
        $hashChanged = $scene->hash !== $newHash;

        $scene->update([
            'narration' => $narration,
            'prompt' => $prompt,
            'hash' => $newHash,
            'approved' => $hashChanged ? false : $scene->approved,
            'revision' => $hashChanged ? $job->revision : $scene->revision,
            'audio_path' => $narrationChanged ? null : $scene->audio_path,
            'image_path' => $promptChanged ? null : $scene->image_path,
        ]);

        if ($hashChanged) {
            Event::create([
                'job_id' => $job->id,
                'from_status' => $job->status,
                'to_status' => $job->status,
                'actor' => 'user',
                'note' => "Edited scene {$scene->scene_key} inline",
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['scene' => $scene->fresh()]);
        }

        return redirect()->route('jobs.show', $job)->with('success', "Updated {$scene->scene_key}.");
    }

    public function toggleChapterApproval(Request $request, Job $job, Chapter $chapter): RedirectResponse|JsonResponse
    {
        abort_if($chapter->job_id !== $job->id, 404);

        $newState = ! $chapter->approved;
        $chapter->update(['approved' => $newState]);
        $chapter->scenes()->update(['approved' => $newState]);

        if ($request->wantsJson()) {
            return response()->json(['approved' => $newState]);
        }

        return redirect()->route('jobs.show', $job);
    }

    public function media(Job $job, string $folder, string $filename): BinaryFileResponse
    {
        abort_unless(in_array($folder, ['audio', 'assets', 'exports', 'reference'], true), 404);

        $safeName = basename($filename);
        $path = $job->storageDir("{$folder}/{$safeName}");
        abort_unless(is_file($path), 404);

        return response()->file($path);
    }

    public function rootFile(Job $job, string $filename): BinaryFileResponse
    {
        abort_unless(in_array($filename, ['out.mp4', 'thumbnail.png', 'metadata.json'], true), 404);

        $path = $job->storageDir($filename);
        abort_unless(is_file($path), 404);

        return response()->file($path);
    }

    public function downloadExport(Job $job, string $platform): BinaryFileResponse
    {
        $safePlatform = basename($platform);
        $path = $job->storageDir("exports/{$safePlatform}.mp4");
        abort_unless(is_file($path), 404);

        return response()->download($path, "reelforge-job-{$job->id}-{$safePlatform}.mp4");
    }

    private function dispatchStageWorker(Job $job): void
    {
        match ($job->stage) {
            Job::STAGE_ASSETS => GenerateAssets::dispatch($job->id),
            Job::STAGE_RENDER => RenderVideo::dispatch($job->id),
            Job::STAGE_UPLOAD => UploadVideo::dispatch($job->id),
            default => null,
        };
    }
}
