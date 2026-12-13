@extends('layouts.app')

@section('title', 'Health — ' . config('reelforge.ui.app_name'))

@section('content')
<div class="max-w-4xl mx-auto space-y-5">
    <div class="flex items-center justify-between">
        <h1 class="text-lg font-semibold text-white">System Health</h1>
        <div class="flex gap-2">
            <form action="{{ route('health.recover') }}" method="POST">@csrf
                <button class="rounded-lg border border-slate-700 hover:border-slate-600 px-3 py-1.5 text-xs text-slate-200">Recover expired leases</button>
            </form>
            <form action="{{ route('health.backup') }}" method="POST">@csrf
                <button class="rounded-lg bg-indigo-600 hover:bg-indigo-500 px-3 py-1.5 text-xs font-medium text-white">Backup database now</button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        @foreach ([
            ['Queue pending', $r['queue_pending']],
            ['Queue failed', $r['queue_failed']],
            ['Stuck jobs', $r['stuck']->count()],
            ['Media on disk', $r['storage_mb'] . ' MB'],
        ] as [$name, $val])
            <div class="rounded-xl border border-slate-800 bg-slate-900 p-4">
                <div class="text-xs text-slate-400">{{ $name }}</div>
                <div class="mt-1 text-xl font-semibold text-white">{{ $val }}</div>
            </div>
        @endforeach
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
        <h2 class="text-sm font-semibold text-white mb-3">Jobs by status</h2>
        <div class="flex flex-wrap gap-2 text-xs">
            @forelse ($r['by_status'] as $status => $count)
                <a href="{{ route('jobs.index', ['status' => $status]) }}" class="rounded-full border border-slate-700 px-3 py-1 text-slate-200 hover:border-slate-500">
                    {{ str_replace('_', ' ', $status) }}: <strong>{{ $count }}</strong>
                </a>
            @empty
                <span class="text-slate-500">No jobs yet.</span>
            @endforelse
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
        <h2 class="text-sm font-semibold text-white mb-3">Tools</h2>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
            @foreach ($r['tools'] as $name => $ok)
                <div class="rounded-lg border px-3 py-2 {{ $ok ? 'border-emerald-500/40 text-emerald-300 bg-emerald-950/20' : 'border-amber-500/40 text-amber-300 bg-amber-950/20' }}">
                    {{ $ok ? '✓' : '✕' }} {{ $name }}
                </div>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-slate-500">Missing tools are fine if you use the <em>dummy</em> drivers in Settings.</p>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
        <h2 class="text-sm font-semibold text-white mb-3">Needs attention</h2>
        @forelse ($r['stuck']->concat($r['failed'])->unique('id') as $job)
            <a href="{{ route('jobs.show', $job) }}" class="block rounded-lg border border-slate-800 hover:border-slate-700 bg-slate-950 px-3 py-2 mb-2 text-xs">
                <span class="font-mono text-slate-400">#{{ $job->id }}</span>
                <span class="text-white">{{ $job->title }}</span>
                <span class="ml-2 text-rose-300">{{ $job->status === 'running' ? 'lease expired' : 'failed' }} @ {{ $job->stage }}</span>
                @if ($job->error)<div class="mt-1 text-slate-500 truncate">{{ $job->error }}</div>@endif
            </a>
        @empty
            <p class="text-xs text-slate-500">Nothing stuck or failed.</p>
        @endforelse
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900 p-5 text-xs text-slate-400">
        Backups: <strong class="text-slate-200">{{ $r['backup_count'] }}</strong>
        @if ($r['last_backup']) &bull; latest <code class="text-slate-300">{{ basename($r['last_backup']) }}</code> @endif
        &bull; stored in <code>storage/app/backups</code> (a daily backup runs via the scheduler).
    </div>
</div>
@endsection
