<?php

namespace App\Services;

use App\Models\Chapter;
use App\Models\Comment;
use App\Models\Job;
use App\Models\Scene;
use Illuminate\Support\Facades\DB;

class ScriptSubmitter
{
    public function __construct(private ScriptLinter $linter)
    {
    }

    /**
     * Lint and persist a script payload for a running job.
     *
     * @return list<string> Lint errors (empty on success). On lint failure the job is sent back.
     */
    public function submit(Job $job, array $payload, string $actor): array
    {
        $errors = $this->linter->lint($job, $payload);

        if (! empty($errors)) {
            foreach ($errors as $error) {
                Comment::create([
                    'job_id' => $job->id,
                    'scene_id' => null,
                    'text' => "[Script Linter] {$error}",
                    'resolved' => false,
                    'revision' => $job->revision,
                ]);
            }

            $job->markAwaitingReview('linter', 'Script submitted with linting errors.');
            $job->sendBack('linter', 'Script failed linting checks.');

            return $errors;
        }

        DB::transaction(function () use ($job, $payload, $actor) {
            $existingScenes = $job->scenes()->get()->keyBy('scene_key');
            $submittedKeys = [];
            $scenePosition = 1;

            $job->chapters()->delete();

            foreach ($payload['chapters'] as $cIndex => $chapterData) {
                $chapter = Chapter::create([
                    'job_id' => $job->id,
                    'chapter_key' => $chapterData['id'] ?? ('ch_' . str_pad((string) ($cIndex + 1), 2, '0', STR_PAD_LEFT)),
                    'position' => $cIndex + 1,
                    'title' => (string) $chapterData['title'],
                    'summary' => $chapterData['summary'] ?? null,
                    'approved' => false,
                ]);

                foreach ($chapterData['scenes'] ?? [] as $sceneData) {
                    $sceneKey = (string) $sceneData['id'];
                    $submittedKeys[] = $sceneKey;

                    $narration = trim((string) $sceneData['narration']);
                    $prompt = trim((string) $sceneData['prompt']);
                    $hash = Scene::computeHash($narration, $prompt);

                    /** @var Scene|null $existing */
                    $existing = $existingScenes->get($sceneKey);

                    if ($existing && $existing->hash === $hash) {
                        $existing->update(['chapter_id' => $chapter->id, 'position' => $scenePosition]);
                    } elseif ($existing) {
                        $narrationChanged = trim((string) $existing->narration) !== $narration;
                        $promptChanged = trim((string) $existing->prompt) !== $prompt;

                        $existing->update([
                            'chapter_id' => $chapter->id,
                            'position' => $scenePosition,
                            'narration' => $narration,
                            'prompt' => $prompt,
                            'hash' => $hash,
                            'approved' => false,
                            'revision' => $job->revision,
                            'audio_path' => $narrationChanged ? null : $existing->audio_path,
                            'image_path' => $promptChanged ? null : $existing->image_path,
                        ]);
                    } else {
                        Scene::create([
                            'job_id' => $job->id,
                            'chapter_id' => $chapter->id,
                            'scene_key' => $sceneKey,
                            'position' => $scenePosition,
                            'narration' => $narration,
                            'prompt' => $prompt,
                            'hash' => $hash,
                            'approved' => false,
                            'revision' => $job->revision,
                        ]);
                    }

                    $scenePosition++;
                }
            }

            if (! empty($submittedKeys)) {
                $job->scenes()->whereNotIn('scene_key', $submittedKeys)->delete();
            }

            $metadata = $payload['metadata'] ?? [];
            if (! empty($metadata)) {
                $job->metadata = $metadata;
                if (! empty($metadata['title'])) {
                    $job->title = (string) $metadata['title'];
                }
                $job->save();

                foreach ($job->targets()->get() as $target) {
                    $target->update([
                        'caption' => $metadata['caption'] ?? $target->caption,
                        'hashtags' => $metadata['hashtags'] ?? $target->hashtags,
                    ]);
                }
            }

            $job->markAwaitingReview($actor, 'Submitted script with ' . count($submittedKeys) . ' scenes');
        });

        // With the 'agent' image driver, images come after the script; adopting them triggers express advance.
        if (config('reelforge.image.driver') !== 'agent') {
            $job->maybeAutoApprove();
        }

        return [];
    }

    /**
     * Build the agent task payload (same shape as reelforge:next).
     */
    public function taskPayload(Job $job): array
    {
        $job->load(['chapters', 'scenes', 'comments' => fn ($q) => $q->where('resolved', false), 'targets']);

        $styleGuide = is_file(base_path('STYLE.md')) ? file_get_contents(base_path('STYLE.md')) : '';
        $brand = is_file(base_path('brand.json')) ? json_decode((string) file_get_contents(base_path('brand.json')), true) : [];

        return [
            'job' => [
                'id' => $job->id,
                'title' => $job->title,
                'video_type' => $job->video_type,
                'format' => $job->format,
                'stage' => $job->stage,
                'status' => $job->status,
                'revision' => $job->revision,
                'outline_approved' => $job->outline_approved,
                'custom_prompt' => $job->custom_prompt,
                'targets' => $job->targets->pluck('platform')->values()->all(),
            ],
            'format_preset' => $job->formatPreset(),
            'chapters' => $job->chapters->map(fn ($c) => [
                'id' => $c->chapter_key ?? "ch_{$c->position}",
                'title' => $c->title,
                'summary' => $c->summary,
                'approved' => $c->approved,
            ])->values()->all(),
            'scenes' => $job->scenes->map(fn ($s) => [
                'id' => $s->scene_key,
                'chapter_id' => $s->chapter_id,
                'position' => $s->position,
                'narration' => $s->narration,
                'prompt' => $s->prompt,
                'approved' => $s->approved,
            ])->values()->all(),
            'unresolved_comments' => $job->comments->map(fn ($c) => [
                'id' => $c->id,
                'scene_key' => $c->scene?->scene_key,
                'text' => $c->text,
                'revision' => $c->revision,
            ])->values()->all(),
            'style_guide' => $styleGuide,
            'reference' => ($job->reference_url || $job->reference_transcript || $job->reference_path) ? [
                'url' => $job->reference_url,
                'has_uploaded_video' => (bool) $job->reference_path,
                'transcript' => $job->reference_transcript,
                'instruction' => 'Study the reference for hook, structure, pacing and tone. Write an ORIGINAL script on the job topic; do not copy its wording or reuse its footage.',
            ] : null,
            'agent_instructions' => config('reelforge.prompts.agent_instructions'),
            'image_style' => [
                'prefix' => config('reelforge.prompts.image_prefix'),
                'suffix' => config('reelforge.prompts.image_suffix'),
                'note' => 'Applied automatically when images are generated; do not repeat in scene prompts.',
            ],
            'brand' => $brand,
        ];
    }
}
