@extends('layouts.app')

@section('title', "Job #{$job->id}: {$job->title} — Reelforge")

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
    $badge = $badgeClasses[$job->status] ?? $badgeClasses['queued'];
    $sceneIds = $job->scenes->pluck('id')->values()->all();
@endphp

<div
    x-data="{
        sceneIds: @json($sceneIds),
        activeIndex: 0,
        focusScene(idx) {
            if (idx < 0 || idx >= this.sceneIds.length) return;
            this.activeIndex = idx;
            const el = document.getElementById('scene-card-' + this.sceneIds[idx]);
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        },
        handleKey(e) {
            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) return;
            if (e.key.toLowerCase() === 'j') {
                e.preventDefault();
                this.focusScene(this.activeIndex + 1);
            } else if (e.key.toLowerCase() === 'k') {
                e.preventDefault();
                this.focusScene(this.activeIndex - 1);
            } else if (e.key.toLowerCase() === 'c') {
                e.preventDefault();
                const id = this.sceneIds[this.activeIndex];
                const input = document.getElementById('comment-input-' + id);
                if (input) input.focus();
            } else if (e.key.toLowerCase() === 'a') {
                e.preventDefault();
                const id = this.sceneIds[this.activeIndex];
                const btn = document.getElementById('approve-btn-' + id);
                if (btn) btn.click();
            }
        }
    }"
    @keydown.window="handleKey($event)"
    class="space-y-6"
>
    {{-- Job Header --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('jobs.index') }}" class="text-xs text-slate-400 hover:text-white">&larr; Inbox</a>
                    <span class="text-xs font-mono text-slate-500">#{{ $job->id }}</span>
                    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $badge }}">
                        {{ str_replace('_', ' ', $job->status) }}
                    </span>
                </div>
                <h1 class="mt-2 text-xl font-bold text-white">{{ $job->title }}</h1>
                <div class="mt-1 flex flex-wrap items-center gap-3 text-xs text-slate-400">
                    <span>Format: <strong class="text-slate-200 uppercase">{{ $job->video_type }}</strong> ({{ $preset['ratio'] }})</span>
                    <span>&bull;</span>
                    <span>Stage: <strong class="text-indigo-300">{{ $job->stage }}</strong></span>
                    <span>&bull;</span>
                    <span>Revision: <strong class="text-slate-200">{{ $job->revision }}</strong></span>
                    @if ($job->locked_by)
                        <span>&bull;</span>
                        <span>Locked by: <code class="text-slate-300">{{ $job->locked_by }}</code></span>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($job->video_type !== 'long')
                    <form action="{{ route('jobs.express', $job) }}" method="POST">
                        @csrf
                        <button type="submit" class="rounded-lg border px-3 py-1.5 text-xs font-medium {{ $job->express ? 'border-indigo-500/50 bg-indigo-500/15 text-indigo-200 hover:bg-indigo-500/25' : 'border-slate-700 text-slate-400 hover:border-slate-600 hover:text-slate-200' }}">
                            ⚡ Express: {{ $job->express ? 'ON' : 'OFF' }}
                        </button>
                    </form>
                @endif
                @if ($job->scenes->isNotEmpty())
                    <a href="{{ route('jobs.captions', $job) }}" class="rounded-lg border border-slate-700 hover:border-slate-600 px-3 py-1.5 text-xs text-slate-200">Captions (.srt)</a>
                @endif
                <form action="{{ route('jobs.duplicate', $job) }}" method="POST">
                    @csrf
                    <button type="submit" class="rounded-lg border border-slate-700 hover:border-slate-600 px-3 py-1.5 text-xs text-slate-200">Duplicate</button>
                </form>
                <form action="{{ route('jobs.destroy', $job) }}" method="POST" onsubmit="return confirm('Delete job #{{ $job->id }} and all its files? This cannot be undone.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-lg border border-rose-500/40 hover:bg-rose-950/40 px-3 py-1.5 text-xs text-rose-300">Delete</button>
                </form>
            </div>

            @if ($job->status === 'failed')
                <form action="{{ route('jobs.retry', $job) }}" method="POST">
                    @csrf
                    <button type="submit" class="rounded-lg bg-rose-600 hover:bg-rose-500 px-4 py-2 text-sm font-medium text-white">
                        Retry Stage
                    </button>
                </form>
            @endif
        </div>

        @if ($job->error)
            <div class="mt-4 rounded-lg border border-rose-500/40 bg-rose-950/40 p-3 text-xs text-rose-200 font-mono">
                {{ $job->error }}
            </div>
        @endif

        <div class="mt-3 text-xs text-slate-500">
            Shortcuts: <kbd class="px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">J</kbd>/<kbd class="px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">K</kbd> next/prev scene,
            <kbd class="px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">A</kbd> toggle scene approval,
            <kbd class="px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">C</kbd> comment.
        </div>
    </div>

    {{-- Custom Prompt --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
        <h2 class="text-sm font-semibold text-white mb-1">Custom prompt for the AI agent</h2>
        <p class="text-xs text-slate-400 mb-3">Extra instructions for this video only (tone, audience, must-include points). Sent to the agent in <code>custom_prompt</code>. After editing, use <strong>Send back to agent</strong> so it rewrites with the new prompt.</p>
        <form action="{{ route('jobs.prompt', $job) }}" method="POST" class="space-y-2">
            @csrf @method('PATCH')
            <textarea name="custom_prompt" rows="3" placeholder="e.g. Funny tone, target beginners, end with a question." class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none">{{ old('custom_prompt', $job->custom_prompt) }}</textarea>
            <button type="submit" class="rounded-lg bg-slate-800 hover:bg-slate-700 px-3 py-1.5 text-xs text-slate-200">Save prompt</button>
        </form>
    </div>

    {{-- Reference Video --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
        <div class="flex items-center justify-between mb-1">
            <h2 class="text-sm font-semibold text-white">Reference video <span class="text-slate-500 font-normal">(optional)</span></h2>
            @if ($job->reference_url || $job->reference_path || $job->reference_transcript)
                <span class="text-xs rounded bg-indigo-500/20 text-indigo-300 px-2 py-0.5">sent to agent</span>
            @endif
        </div>
        <p class="text-xs text-slate-400 mb-3">Give the agent a video to learn from: a link and/or an uploaded file. It studies the hook, structure, pacing and tone, then writes an <em>original</em> script. Only reference content you have rights to.</p>

        @if ($job->reference_path)
            <div class="mb-3 space-y-2">
                <video controls class="w-full max-h-64 rounded-lg bg-black">
                    <source src="{{ route('jobs.media', [$job, 'reference', basename($job->reference_path)]) }}">
                </video>
                <div class="flex flex-wrap gap-3 text-xs">
                    <form action="{{ route('jobs.reference.transcribe', $job) }}" method="POST">@csrf
                        <button class="rounded-lg border border-slate-700 hover:border-slate-600 px-3 py-1.5 text-slate-200">Transcribe speech</button>
                    </form>
                    <form action="{{ route('jobs.reference.remove', $job) }}" method="POST" onsubmit="return confirm('Remove the reference video file?')">@csrf @method('DELETE')
                        <button class="px-2 py-1.5 text-rose-300 underline">Remove video</button>
                    </form>
                </div>
            </div>
        @endif

        <form action="{{ route('jobs.reference.save', $job) }}" method="POST" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs text-slate-300 mb-1">Reference link (YouTube, Reel, TikTok...)</label>
                    <input type="url" name="reference_url" value="{{ old('reference_url', $job->reference_url) }}" placeholder="https://..." class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs text-slate-300 mb-1">Or upload a video (mp4, mov, webm)</label>
                    <input type="file" name="video" accept="video/*" class="w-full text-xs text-slate-300 file:mr-2 file:rounded file:border-0 file:bg-slate-800 file:px-2.5 file:py-1.5 file:text-slate-200">
                </div>
            </div>
            <div>
                <label class="block text-xs text-slate-300 mb-1">Reference transcript / notes <span class="text-slate-500">(paste, or fill automatically with Transcribe)</span></label>
                <textarea name="reference_transcript" rows="4" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none" placeholder="What works in this video? Hook, pacing, structure...">{{ old('reference_transcript', $job->reference_transcript) }}</textarea>
            </div>
            <button type="submit" class="rounded-lg bg-slate-800 hover:bg-slate-700 px-3 py-1.5 text-xs text-slate-200">Save reference</button>
        </form>
    </div>

    {{-- Manual Voiceover --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
        <div class="flex items-center justify-between mb-1">
            <h2 class="text-sm font-semibold text-white">Voiceover &amp; Captions</h2>
            @if ($job->voiceover_path)
                <span class="text-xs rounded bg-emerald-500/20 text-emerald-300 px-2 py-0.5">manual voiceover attached</span>
            @endif
        </div>
        <p class="text-xs text-slate-400 mb-3">
            Upload your own recorded audio. Reelforge builds <code>captions.srt</code> from it automatically
            (speech recognition) and times every scene to your voice. Optionally attach your own <code>.srt</code> to skip recognition.
        </p>

        @if ($job->voiceover_path)
            <div class="mb-3 space-y-2">
                <audio controls class="w-full h-9">
                    <source src="{{ route('jobs.media', [$job, 'audio', basename($job->voiceover_path)]) }}">
                </audio>
                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-400">
                    <span>Length: <strong class="text-slate-200">{{ $job->voiceover_seconds }}s</strong></span>
                    @if ($job->captions_path)
                        <a href="{{ route('jobs.captions', $job) }}" class="text-indigo-300 underline">Download captions.srt</a>
                    @endif
                    <form action="{{ route('jobs.voiceover.remove', $job) }}" method="POST" onsubmit="return confirm('Remove the uploaded voiceover and captions?')">
                        @csrf @method('DELETE')
                        <button class="text-rose-300 hover:text-rose-200 underline">Remove</button>
                    </form>
                </div>
            </div>
        @endif

        @if ($job->status !== 'running')
            <form action="{{ route('jobs.voiceover.upload', $job) }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                @csrf
                <div>
                    <label class="block text-xs text-slate-300 mb-1">Audio file (mp3, wav, m4a...)</label>
                    <input type="file" name="audio" required accept="audio/*,.mp3,.wav,.m4a,.aac,.ogg,.flac" class="w-full text-xs text-slate-300 file:mr-2 file:rounded file:border-0 file:bg-slate-800 file:px-2.5 file:py-1.5 file:text-slate-200">
                </div>
                <div>
                    <label class="block text-xs text-slate-300 mb-1">Your SRT (optional)</label>
                    <input type="file" name="srt" accept=".srt,.txt" class="w-full text-xs text-slate-300 file:mr-2 file:rounded file:border-0 file:bg-slate-800 file:px-2.5 file:py-1.5 file:text-slate-200">
                </div>
                <button type="submit" class="rounded-lg bg-indigo-600 hover:bg-indigo-500 px-4 py-2 text-xs font-medium text-white">
                    {{ $job->voiceover_path ? 'Replace' : 'Upload' }} &amp; generate captions
                </button>
            </form>
        @endif
    </div>

    {{-- Platform Export Panel --}}
    @if ($job->targets->isNotEmpty())
        <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
            <h2 class="text-sm font-semibold text-white mb-3">Platform Targets</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                @foreach ($job->targets as $target)
                    @php
                        $hashtagsText = is_array($target->hashtags) ? implode(' ', $target->hashtags) : '';
                        $fullCaption = trim(($target->caption ?? '') . "\n\n" . $hashtagsText);
                    @endphp
                    <div class="rounded-lg border border-slate-800 bg-slate-950 p-4 flex flex-col justify-between gap-3">
                        <div>
                            <div class="flex items-center justify-between">
                                <span class="font-medium text-sm uppercase text-white">{{ $target->platform }}</span>
                                <span class="text-xs px-2 py-0.5 rounded bg-slate-800 text-slate-300">{{ $target->status }}</span>
                            </div>
                            @if ($target->external_id)
                                <p class="mt-1 text-xs text-emerald-400 font-mono">ID: {{ $target->external_id }}</p>
                            @endif
                            @if ($fullCaption !== '')
                                <p class="mt-2 text-xs text-slate-400 line-clamp-3">{{ $fullCaption }}</p>
                            @endif
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if ($target->exported_path)
                                <a href="{{ route('jobs.exports.download', [$job, $target->platform]) }}" class="rounded bg-indigo-600 hover:bg-indigo-500 px-2.5 py-1.5 text-xs font-medium text-white">
                                    Download video
                                </a>
                            @endif
                            @if ($fullCaption !== '')
                                <button
                                    type="button"
                                    x-data="{ copied: false }"
                                    @click="navigator.clipboard.writeText(@js($fullCaption)); copied = true; setTimeout(() => copied = false, 1500)"
                                    class="rounded border border-slate-700 hover:border-slate-600 px-2.5 py-1.5 text-xs text-slate-200"
                                >
                                    <span x-show="!copied">Copy caption</span>
                                    <span x-show="copied" class="text-emerald-400">Copied!</span>
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- General Job Comments --}}
    @if ($job->comments->isNotEmpty())
        <div class="rounded-xl border border-orange-500/40 bg-orange-950/20 p-4 space-y-2">
            <h2 class="text-sm font-semibold text-orange-200">Job-level Comments</h2>
            @foreach ($job->comments as $comment)
                <div class="text-xs text-orange-100 flex items-center justify-between">
                    <span>{{ $comment->text }}</span>
                    <span class="text-orange-400">{{ $comment->resolved ? 'Resolved' : 'Open' }}</span>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Chapters & Scenes --}}
    @if ($job->scenes->isEmpty() && $job->chapters->isEmpty())
        <div class="rounded-xl border border-dashed border-slate-800 bg-slate-900/50 p-8 text-center text-sm text-slate-400">
            No scenes yet. Run <code class="text-indigo-300">php artisan reelforge:next --stage=script</code> with your AI agent to generate the script.
        </div>
    @else
        @foreach ($job->chapters as $chapter)
            <div class="space-y-3">
                <div class="flex items-center justify-between border-b border-slate-800 pb-2">
                    <div>
                        <h2 class="text-base font-semibold text-white">
                            Chapter {{ $chapter->position }}: {{ $chapter->title }}
                        </h2>
                        @if ($chapter->summary)
                            <p class="text-xs text-slate-400">{{ $chapter->summary }}</p>
                        @endif
                    </div>
                    <form action="{{ route('jobs.chapters.approve', [$job, $chapter]) }}" method="POST">
                        @csrf
                        <button type="submit" class="rounded-lg border px-3 py-1 text-xs font-medium {{ $chapter->approved ? 'border-emerald-500/40 bg-emerald-500/20 text-emerald-300' : 'border-slate-700 bg-slate-800 text-slate-300 hover:text-white' }}">
                            {{ $chapter->approved ? 'Chapter Approved' : 'Approve Chapter' }}
                        </button>
                    </form>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach ($chapter->scenes as $scene)
                        @php $sceneIdx = array_search($scene->id, $sceneIds, true); @endphp
                        <div
                            id="scene-card-{{ $scene->id }}"
                            x-data="{ editing: false }"
                            @click="activeIndex = {{ (int) $sceneIdx }}"
                            :class="activeIndex === {{ (int) $sceneIdx }} ? 'ring-2 ring-indigo-500/70' : ''"
                            class="rounded-xl border border-slate-800 bg-slate-900 p-4 space-y-3 transition"
                        >
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-mono font-semibold text-indigo-300">{{ $scene->scene_key }}</span>
                                    <span class="text-xs text-slate-500">#{{ $scene->position }}</span>
                                    <span class="text-[11px] font-mono text-slate-600" title="Content Hash">{{ substr($scene->hash, 0, 7) }}</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="editing = !editing"
                                        class="rounded-md px-2.5 py-1 text-xs font-medium bg-slate-800 text-slate-300 hover:bg-slate-700"
                                    >
                                        <span x-show="!editing">Edit</span>
                                        <span x-show="editing">Cancel</span>
                                    </button>
                                    <form action="{{ route('jobs.scenes.approve', [$job, $scene]) }}" method="POST">
                                        @csrf
                                        <button
                                            id="approve-btn-{{ $scene->id }}"
                                            type="submit"
                                            class="rounded-md px-2.5 py-1 text-xs font-medium {{ $scene->approved ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' }}"
                                        >
                                            {{ $scene->approved ? 'Approved' : 'Approve' }}
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <div x-show="!editing" class="space-y-2 text-sm">
                                <div>
                                    <div class="text-[11px] uppercase tracking-wider text-slate-500">Narration</div>
                                    <p class="text-slate-100 mt-0.5">{{ $scene->narration }}</p>
                                </div>
                                <div>
                                    <div class="text-[11px] uppercase tracking-wider text-slate-500">Visual Prompt</div>
                                    <p class="text-slate-300 text-xs mt-0.5">{{ $scene->prompt }}</p>
                                </div>
                            </div>

                            <form x-show="editing" x-cloak action="{{ route('jobs.scenes.update', [$job, $scene]) }}" method="POST" class="space-y-2 text-sm">
                                @csrf
                                @method('PATCH')
                                <div>
                                    <label class="text-[11px] uppercase tracking-wider text-slate-400">Narration</label>
                                    <textarea name="narration" rows="3" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-white focus:border-indigo-500 focus:outline-none">{{ $scene->narration }}</textarea>
                                </div>
                                <div>
                                    <label class="text-[11px] uppercase tracking-wider text-slate-400">Visual Prompt</label>
                                    <textarea name="prompt" rows="3" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-white focus:border-indigo-500 focus:outline-none">{{ $scene->prompt }}</textarea>
                                </div>
                                <div class="flex justify-end gap-2">
                                    <button type="submit" class="rounded-lg bg-indigo-600 hover:bg-indigo-500 px-3 py-1.5 text-xs font-medium text-white">
                                        Save Scene
                                    </button>
                                </div>
                            </form>

                            @if ($scene->image_path)
                                <div class="rounded-lg overflow-hidden border border-slate-800 bg-slate-950">
                                    <img
                                        src="{{ route('jobs.media', [$job, 'assets', basename($scene->image_path)]) }}"
                                        alt="{{ $scene->scene_key }}"
                                        class="w-full max-h-64 object-contain"
                                    >
                                </div>
                            @endif

                            @if ($scene->audio_path)
                                <audio controls class="w-full h-9">
                                    <source src="{{ route('jobs.media', [$job, 'audio', basename($scene->audio_path)]) }}">
                                </audio>
                            @endif

                            {{-- Scene Comments --}}
                            <div class="pt-2 border-t border-slate-800 space-y-2">
                                @foreach ($scene->comments as $comment)
                                    <div class="rounded bg-slate-950 px-2.5 py-1.5 text-xs flex items-center justify-between gap-2 {{ $comment->resolved ? 'text-slate-500 line-through' : 'text-amber-200 border border-amber-500/30' }}">
                                        <span>{{ $comment->text }}</span>
                                        <span class="text-[10px] uppercase">{{ $comment->resolved ? 'resolved' : 'open' }}</span>
                                    </div>
                                @endforeach

                                <form action="{{ route('jobs.scenes.comment', [$job, $scene]) }}" method="POST" class="flex gap-2">
                                    @csrf
                                    <input
                                        id="comment-input-{{ $scene->id }}"
                                        name="text"
                                        type="text"
                                        required
                                        placeholder="Add scene comment..."
                                        class="flex-1 rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-xs text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                                    >
                                    <button type="submit" class="rounded-lg bg-slate-800 hover:bg-slate-700 px-3 py-1.5 text-xs text-slate-200">
                                        Comment
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    @endif

    {{-- Event History --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900 p-5">
        <h2 class="text-sm font-semibold text-white mb-3">Audit History</h2>
        <div class="space-y-1.5 text-xs">
            @foreach ($job->events as $event)
                <div class="flex flex-wrap items-center gap-2 text-slate-400">
                    <span class="font-mono text-slate-500">{{ $event->created_at?->format('Y-m-d H:i:s') }}</span>
                    <span class="text-indigo-300 font-medium">{{ $event->actor }}</span>
                    <span>{{ $event->from_status ?? 'new' }} &rarr; <strong class="text-slate-200">{{ $event->to_status }}</strong></span>
                    @if ($event->note)
                        <span class="text-slate-500">— {{ $event->note }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- Sticky Action Bar --}}
@if ($job->status === 'awaiting_review')
    <div class="fixed bottom-0 inset-x-0 border-t border-slate-800 bg-slate-900/95 backdrop-blur z-30">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
            <form action="{{ route('jobs.send-back', $job) }}" method="POST" class="flex flex-1 items-center gap-2 max-w-xl">
                @csrf
                <input
                    name="note"
                    type="text"
                    placeholder="Optional revision note..."
                    class="flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-orange-500 focus:outline-none"
                >
                <button type="submit" class="rounded-lg border border-orange-500/50 bg-orange-600/20 hover:bg-orange-600/30 px-4 py-2 text-xs font-medium text-orange-200">
                    Send back to agent
                </button>
            </form>

            <form action="{{ route('jobs.approve', $job) }}" method="POST">
                @csrf
                <button type="submit" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-5 py-2 text-sm font-semibold text-white shadow">
                    Approve &amp; run next
                </button>
            </form>
        </div>
    </div>
@endif
@endsection
