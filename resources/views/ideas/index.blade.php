@extends('layouts.app')

@section('title', 'Ideas Backlog — Reelforge')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-1">
        <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
            <h2 class="text-base font-semibold text-white mb-4">Add Video Idea</h2>
            <form action="{{ route('ideas.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="topic" class="block text-xs font-medium text-slate-300 mb-1">Topic</label>
                    <input
                        id="topic"
                        name="topic"
                        type="text"
                        required
                        placeholder="e.g. Why SQLite is great for local apps"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="video_type" class="block text-xs font-medium text-slate-300 mb-1">Format</label>
                    <select id="video_type" name="video_type" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                        @foreach ($formats as $key => $preset)
                            <option value="{{ $key }}">{{ $preset['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="score" class="block text-xs font-medium text-slate-300 mb-1">Score (0–100)</label>
                    <input id="score" name="score" type="number" min="0" max="100" value="75" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                </div>

                <button type="submit" class="w-full rounded-lg bg-indigo-600 hover:bg-indigo-500 px-4 py-2 text-sm font-medium text-white">
                    Save Idea
                </button>
            </form>
        </div>
    </div>

    <div class="lg:col-span-2 space-y-3">
        <h1 class="text-lg font-semibold text-white">Idea Backlog</h1>
        @if ($ideas->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-800 bg-slate-900/50 p-10 text-center text-sm text-slate-400">
                No ideas yet. Add one on the left!
            </div>
        @else
            @foreach ($ideas as $idea)
                <div class="rounded-xl border border-slate-800 bg-slate-900 p-4 flex items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-mono px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300">{{ $idea->score }}</span>
                            <h3 class="font-medium text-white">{{ $idea->topic }}</h3>
                        </div>
                        <div class="mt-1 text-xs text-slate-400">
                            <span class="uppercase font-mono">{{ $idea->video_type }}</span>
                            &bull;
                            <span>Status: {{ $idea->status }}</span>
                        </div>
                    </div>

                    @if ($idea->job_id)
                        <a href="{{ route('jobs.show', $idea->job_id) }}" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-200 hover:border-slate-600">
                            View Job #{{ $idea->job_id }}
                        </a>
                    @else
                        <form action="{{ route('ideas.promote', $idea) }}" method="POST">
                            @csrf
                            <button type="submit" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-3 py-1.5 text-xs font-medium text-white">
                                Promote to Job
                            </button>
                        </form>
                    @endif
                </div>
            @endforeach
        @endif
    </div>
</div>
@endsection
