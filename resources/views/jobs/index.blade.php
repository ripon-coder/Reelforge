@extends('layouts.app')

@section('title', 'Inbox — Reelforge')

@section('content')
@php
    $badgeClasses = [
        'awaiting_review' => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
        'running' => 'bg-sky-500/20 text-sky-300 border-sky-500/40',
        'queued' => 'bg-slate-700/60 text-slate-200 border-slate-600',
        'needs_revision' => 'bg-orange-500/20 text-orange-300 border-orange-500/40',
        'failed' => 'bg-rose-500/20 text-rose-300 border-rose-500/40',
        'done' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
    ];
@endphp

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-1">
        <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
            <h2 class="text-base font-semibold text-white mb-4">New Video Job</h2>
            <form action="{{ route('jobs.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="title" class="block text-xs font-medium text-slate-300 mb-1">Topic / Title</label>
                    <input
                        id="title"
                        name="title"
                        type="text"
                        required
                        placeholder="e.g. 5 Laravel Queue Tricks"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="custom_prompt" class="block text-xs font-medium text-slate-300 mb-1">Custom prompt <span class="text-slate-500">(optional instructions for the AI)</span></label>
                    <textarea id="custom_prompt" name="custom_prompt" rows="3" placeholder="e.g. Funny tone, target beginners, end with a question." class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none"></textarea>
                </div>

                <div>
                    <label for="video_type" class="block text-xs font-medium text-slate-300 mb-1">Primary Format</label>
                    <select
                        id="video_type"
                        name="video_type"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none"
                    >
                        @foreach ($formats as $key => $preset)
                            <option value="{{ $key }}" @selected($key === config('reelforge.defaults.video_type'))>{{ $preset['label'] }} ({{ $preset['ratio'] }}, max {{ $preset['max_seconds'] }}s)</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <span class="block text-xs font-medium text-slate-300 mb-1.5">Export Targets</span>
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        @foreach ($formats as $key => $preset)
                            <label class="flex items-center gap-2 rounded-lg border border-slate-800 bg-slate-950 px-2.5 py-2 cursor-pointer hover:border-slate-700">
                                <input type="checkbox" name="targets[]" value="{{ $key }}" {{ $key === config('reelforge.defaults.video_type') ? 'checked' : '' }} class="rounded border-slate-700 bg-slate-900 text-indigo-500">
                                <span>{{ $preset['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <label class="flex items-start gap-2.5 rounded-lg border border-indigo-500/30 bg-indigo-950/20 px-3 py-2.5 cursor-pointer hover:border-indigo-500/50">
                    <input type="checkbox" name="express" value="1" @checked(config('reelforge.defaults.express', true)) class="mt-0.5 rounded border-slate-700 bg-slate-900 text-indigo-500">
                    <span class="text-xs">
                        <strong class="text-indigo-200 block">Express mode (1-step review)</strong>
                        <span class="text-slate-400">Auto-advances script &amp; assets so you only review the finished video.</span>
                    </span>
                </label>

                <button type="submit" class="w-full rounded-lg bg-indigo-600 hover:bg-indigo-500 px-4 py-2 text-sm font-medium text-white transition">
                    Create &amp; Queue Job
                </button>
            </form>
        </div>
    </div>

    <div
        class="lg:col-span-2"
        x-data="{
            poll() {
                fetch('{{ route('jobs.poll') }}')
                    .then(r => r.json())
                    .then(data => {
                        if (data.jobs && data.jobs.length !== {{ $totalJobs }}) {
                            window.location.reload();
                        }
                    })
                    .catch(() => {});
            }
        }"
        x-init="setInterval(() => poll(), {{ (int) config('reelforge.ui.poll_seconds', 5) * 1000 }})"
    >
        <div class="flex items-center justify-between mb-3">
            <h1 class="text-lg font-semibold text-white">Jobs Inbox</h1>
            <span class="text-xs text-slate-400">Auto-refreshes every {{ (int) config('reelforge.ui.poll_seconds', 5) }}s</span>
        </div>

        <form method="GET" action="{{ route('jobs.index') }}" class="mb-3 flex flex-wrap gap-2">
            <input name="q" value="{{ $filters['q'] }}" placeholder="Search title..." class="flex-1 min-w-[10rem] rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-white placeholder-slate-500">
            <select name="status" class="rounded-lg border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-white">
                <option value="">All statuses</option>
                @foreach (['queued', 'running', 'awaiting_review', 'needs_revision', 'failed', 'done'] as $s)
                    <option value="{{ $s }}" @selected($filters['status'] === $s)>{{ str_replace('_', ' ', $s) }}</option>
                @endforeach
            </select>
            <select name="type" class="rounded-lg border border-slate-700 bg-slate-950 px-2 py-1.5 text-xs text-white">
                <option value="">All formats</option>
                @foreach ($formats as $key => $preset)
                    <option value="{{ $key }}" @selected($filters['type'] === $key)>{{ $preset['label'] }}</option>
                @endforeach
            </select>
            <button class="rounded-lg bg-slate-800 hover:bg-slate-700 px-3 py-1.5 text-xs text-slate-200">Filter</button>
            @if (array_filter($filters))
                <a href="{{ route('jobs.index') }}" class="px-2 py-1.5 text-xs text-slate-400 hover:text-white">Clear</a>
            @endif
        </form>

        @if ($jobs->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-800 bg-slate-900/50 p-10 text-center text-sm text-slate-400">
                No jobs yet. Create your first video job on the left or promote one from <a href="{{ route('ideas.index') }}" class="text-indigo-400 underline">Ideas</a>.
            </div>
        @else
            <div class="space-y-3">
                @foreach ($jobs as $job)
                    @php
                        $isReview = $job->status === 'awaiting_review';
                        $badge = $badgeClasses[$job->status] ?? $badgeClasses['queued'];
                    @endphp
                    <a
                        href="{{ route('jobs.show', $job) }}"
                        class="block rounded-xl border p-4 transition {{ $isReview ? 'border-amber-500/50 bg-amber-950/15 hover:bg-amber-950/25' : 'border-slate-800 bg-slate-900 hover:border-slate-700' }}"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-mono text-slate-400">#{{ $job->id }}</span>
                                    <h3 class="font-medium text-white">{{ $job->title }}</h3>
                                </div>
                                <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-400">
                                    <span class="uppercase font-mono text-slate-300">{{ $job->video_type }}</span>
                                    <span>&bull;</span>
                                    <span>Stage: <strong class="text-slate-200">{{ $job->stage }}</strong></span>
                                    <span>&bull;</span>
                                    <span>Rev {{ $job->revision }}</span>
                                    @if ($job->targets->isNotEmpty())
                                        <span>&bull;</span>
                                        <span>Targets: {{ $job->targets->pluck('platform')->implode(', ') }}</span>
                                    @endif
                                </div>
                            </div>
                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $badge }}">
                                {{ str_replace('_', ' ', $job->status) }}
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
