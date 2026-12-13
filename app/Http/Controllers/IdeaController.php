<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Idea;
use App\Models\Job;
use App\Models\JobTarget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class IdeaController extends Controller
{
    public function index(): View
    {
        $ideas = Idea::query()
            ->with('job')
            ->orderByDesc('score')
            ->orderByDesc('id')
            ->get();

        return view('ideas.index', [
            'ideas' => $ideas,
            'formats' => config('formats'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'topic' => ['required', 'string', 'max:255'],
            'video_type' => ['required', 'in:reel,short,tiktok,long'],
            'score' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        Idea::create([
            'topic' => $validated['topic'],
            'video_type' => $validated['video_type'],
            'score' => $validated['score'] ?? 50,
            'status' => 'backlog',
        ]);

        return redirect()->route('ideas.index')->with('success', 'Idea added to backlog.');
    }

    public function promote(Idea $idea): RedirectResponse
    {
        if ($idea->job_id) {
            return redirect()->route('jobs.show', $idea->job_id);
        }

        $preset = config("formats.{$idea->video_type}", config('formats.short'));

        $job = DB::transaction(function () use ($idea, $preset) {
            $job = Job::create([
                'title' => $idea->topic,
                'video_type' => $idea->video_type,
                'format' => $preset['ratio'],
                'stage' => Job::STAGE_SCRIPT,
                'status' => Job::STATUS_QUEUED,
                'revision' => 1,
            ]);

            JobTarget::create([
                'job_id' => $job->id,
                'platform' => $idea->video_type,
                'status' => JobTarget::STATUS_PENDING,
            ]);

            Event::create([
                'job_id' => $job->id,
                'from_status' => null,
                'to_status' => Job::STATUS_QUEUED,
                'actor' => 'user',
                'note' => "Promoted from idea #{$idea->id}",
            ]);

            $idea->update([
                'status' => 'promoted',
                'job_id' => $job->id,
            ]);

            return $job;
        });

        return redirect()->route('jobs.show', $job)->with('success', "Idea promoted to Job #{$job->id}.");
    }
}
