<?php

namespace App\Services;

use App\Models\Job;

class ScriptLinter
{
    /**
     * Validate a decoded script.json payload against the job's format preset.
     *
     * @return list<string>
     */
    public function lint(Job $job, array $payload): array
    {
        $errors = [];
        $preset = $job->formatPreset();

        if (isset($payload['video_type']) && $payload['video_type'] !== $job->video_type) {
            $errors[] = "Script video_type '{$payload['video_type']}' does not match job video_type '{$job->video_type}'.";
        }

        $chapters = $payload['chapters'] ?? null;
        if (! is_array($chapters) || count($chapters) === 0) {
            $errors[] = 'Script must contain at least one chapter in "chapters".';

            return $errors;
        }

        $isLongOutlineOnly = $job->video_type === 'long' && ! $job->outline_approved;
        $totalScenes = 0;
        $totalWords = 0;
        $seenSceneKeys = [];

        foreach ($chapters as $cIdx => $chapter) {
            $cNum = $cIdx + 1;
            if (! is_array($chapter) || empty(trim((string) ($chapter['title'] ?? '')))) {
                $errors[] = "Chapter #{$cNum} is missing a title.";
                continue;
            }

            $scenes = $chapter['scenes'] ?? [];
            if ($isLongOutlineOnly && empty($scenes)) {
                if (empty(trim((string) ($chapter['summary'] ?? '')))) {
                    $errors[] = "Long-form outline chapter '{$chapter['title']}' is missing a summary.";
                }
                continue;
            }

            if (! is_array($scenes) || count($scenes) === 0) {
                $errors[] = "Chapter '{$chapter['title']}' has no scenes.";
                continue;
            }

            foreach ($scenes as $sIdx => $scene) {
                $totalScenes++;
                $sNum = $sIdx + 1;
                $sceneId = trim((string) ($scene['id'] ?? ''));

                if ($sceneId === '') {
                    $errors[] = "Chapter '{$chapter['title']}' scene #{$sNum} is missing an 'id'.";
                } elseif (isset($seenSceneKeys[$sceneId])) {
                    $errors[] = "Duplicate scene id '{$sceneId}'.";
                } else {
                    $seenSceneKeys[$sceneId] = true;
                }

                $narration = trim((string) ($scene['narration'] ?? ''));
                $prompt = trim((string) ($scene['prompt'] ?? ''));

                if ($narration === '') {
                    $errors[] = "Scene '{$sceneId}' is missing narration.";
                } else {
                    $totalWords += str_word_count($narration);
                }

                if ($prompt === '') {
                    $errors[] = "Scene '{$sceneId}' is missing visual prompt.";
                }
            }
        }

        if (! $isLongOutlineOnly) {
            [$minScenes, $maxScenes] = $preset['scenes'];
            if ($totalScenes < $minScenes || $totalScenes > $maxScenes) {
                $errors[] = "Scene count ({$totalScenes}) must be between {$minScenes} and {$maxScenes} for '{$job->video_type}'.";
            }

            $estimatedSeconds = (int) ceil($totalWords / 2.5);
            if ($estimatedSeconds > $preset['max_seconds']) {
                $errors[] = "Estimated runtime (~{$estimatedSeconds}s from {$totalWords} words) exceeds max_seconds ({$preset['max_seconds']}s) for '{$job->video_type}'.";
            }
        }

        return $errors;
    }
}
