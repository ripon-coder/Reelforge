<?php

namespace Tests\Unit;

use App\Models\Job;
use App\Services\ScriptLinter;
use Tests\TestCase;

class ScriptLinterTest extends TestCase
{
    public function test_valid_short_script_passes(): void
    {
        $job = new Job(['video_type' => 'short', 'outline_approved' => false]);
        $linter = new ScriptLinter();

        $scenes = [];
        for ($i = 1; $i <= 5; $i++) {
            $scenes[] = [
                'id' => "scene_0{$i}",
                'narration' => 'Short punchy narration sentence for testing.',
                'prompt' => 'Cinematic wide shot of a developer desk.',
            ];
        }

        $errors = $linter->lint($job, [
            'video_type' => 'short',
            'chapters' => [['id' => 'ch_01', 'title' => 'Main', 'scenes' => $scenes]],
        ]);

        $this->assertSame([], $errors);
    }

    public function test_too_few_scenes_fails_lint(): void
    {
        $job = new Job(['video_type' => 'short', 'outline_approved' => false]);
        $linter = new ScriptLinter();

        $errors = $linter->lint($job, [
            'video_type' => 'short',
            'chapters' => [
                [
                    'id' => 'ch_01',
                    'title' => 'Main',
                    'scenes' => [
                        ['id' => 'scene_01', 'narration' => 'Only one scene.', 'prompt' => 'A cat.'],
                    ],
                ],
            ],
        ]);

        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('Scene count (1)', $errors[0]);
    }

    public function test_long_outline_only_passes_before_outline_approval(): void
    {
        $job = new Job(['video_type' => 'long', 'outline_approved' => false]);
        $linter = new ScriptLinter();

        $errors = $linter->lint($job, [
            'video_type' => 'long',
            'chapters' => [
                ['id' => 'ch_01', 'title' => 'Intro', 'summary' => 'Hook and overview.', 'scenes' => []],
                ['id' => 'ch_02', 'title' => 'Deep Dive', 'summary' => 'Core explanation.', 'scenes' => []],
            ],
        ]);

        $this->assertSame([], $errors);
    }
}
