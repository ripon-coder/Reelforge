<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateAssets;
use App\Jobs\RenderVideo;
use App\Jobs\UploadVideo;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Job;
use App\Models\JobTarget;
use App\Services\ScriptSubmitter;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JobApiController extends Controller
{
    private function summary(Job $job): array
    {
        return [
            'id' => $job->id,
            'title' => $job->title,
            'video_type' => $job->video_type,
            'stage' => $job->stage,
            'status' => $job->status,
            'express' => (bool) $job->express,
            'revision' => $job->revision,
            'error' => $job->error,
            'targets' => $job->relationLoaded('targets')
                ? $job->targets->map(fn ($t) => [
                    'platform' => $t->platform,
                    'status' => $t->status,
                    'external_id' => $t->external_id,
                ])->values()->all()
                : [],
            'updated_at' => $job->updated_at?->toIso8601String(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $query = Job::query()->with('targets')->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($stage = $request->query('stage')) {
            $query->where('stage', $stage);
        }

        return response()->json([
            'data' => $query->limit(100)->get()->map(fn (Job $j) => $this->summary($j))->values(),
        ]);
    }

    public function show(Job $job): JsonResponse
    {
        $job->load(['targets', 'chapters', 'scenes', 'comments', 'events']);

        return response()->json([
            'data' => $this->summary($job) + [
                'chapters' => $job->chapters->map(fn ($c) => [
                    'id' => $c->chapter_key,
                    'title' => $c->title,
                    'summary' => $c->summary,
                    'approved' => $c->approved,
                ])->values(),
                'scenes' => $job->scenes->map(fn ($s) => [
                    'id' => $s->scene_key,
                    'position' => $s->position,
                    'narration' => $s->narration,
                    'prompt' => $s->prompt,
                    'approved' => $s->approved,
                ])->values(),
                'comments' => $job->comments->map(fn ($c) => [
                    'id' => $c->id,
                    'scene_id' => $c->scene_id,
                    'text' => $c->text,
                    'resolved' => $c->resolved,
                ])->values(),
                'events' => $job->events->map(fn ($e) => [
                    'from' => $e->from_status,
                    'to' => $e->to_status,
                    'actor' => $e->actor,
                    'note' => $e->note,
                    'at' => $e->created_at?->toIso8601String(),
                ])->values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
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
                'express' => $express,
            ]);

            foreach (array_unique($targets) as $platform) {
                JobTarget::create(['job_id' => $job->id, 'platform' => $platform]);
            }

            Event::create([
                'job_id' => $job->id,
                'from_status' => null,
                'to_status' => Job::STATUS_QUEUED,
                'actor' => 'api',
                'note' => 'Job created via API',
            ]);

            return $job;
        });

        return response()->json(['data' => $this->summary($job->load('targets'))], 201);
    }

    public function next(Request $request, ScriptSubmitter $submitter): JsonResponse
    {
        $stage = (string) $request->query('stage', 'script');
        $actor = (string) $request->query('actor', 'api-agent');

        $job = Job::claimNextForStage($stage, $actor);
        if (! $job) {
            return response()->json(['job' => null]);
        }

        return response()->json($submitter->taskPayload($job));
    }

    public function submit(Request $request, Job $job, ScriptSubmitter $submitter): JsonResponse
    {
        if ($job->status !== Job::STATUS_RUNNING) {
            return response()->json(['message' => "Job must be 'running' (currently '{$job->status}')."], 409);
        }

        $payload = $request->json()->all();
        if (empty($payload)) {
            return response()->json(['message' => 'Request body must be a script JSON object.'], 422);
        }

        $errors = $submitter->submit($job, $payload, (string) $request->query('actor', 'api-agent'));
        if (! empty($errors)) {
            return response()->json(['message' => 'Script failed linting.', 'errors' => $errors], 422);
        }

        return response()->json(['data' => $this->summary($job->refresh()->load('targets'))]);
    }

    public function approve(Job $job): JsonResponse
    {
        try {
            $job->approve('api');
            match ($job->stage) {
                Job::STAGE_ASSETS => GenerateAssets::dispatch($job->id),
                Job::STAGE_RENDER => RenderVideo::dispatch($job->id),
                Job::STAGE_UPLOAD => UploadVideo::dispatch($job->id),
                default => null,
            };
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['data' => $this->summary($job->refresh()->load('targets'))]);
    }

    public function sendBack(Request $request, Job $job): JsonResponse
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        try {
            if (! empty($validated['note'])) {
                Comment::create([
                    'job_id' => $job->id,
                    'text' => $validated['note'],
                    'revision' => $job->revision,
                ]);
            }
            $job->sendBack('api', $validated['note'] ?? null);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['data' => $this->summary($job->refresh()->load('targets'))]);
    }

    public function retry(Job $job): JsonResponse
    {
        try {
            $job->retry('api');
            match ($job->stage) {
                Job::STAGE_ASSETS => GenerateAssets::dispatch($job->id),
                Job::STAGE_RENDER => RenderVideo::dispatch($job->id),
                Job::STAGE_UPLOAD => UploadVideo::dispatch($job->id),
                default => null,
            };
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['data' => $this->summary($job->refresh()->load('targets'))]);
    }
}
