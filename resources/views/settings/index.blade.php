@extends('layouts.app')

@section('title', 'Settings — ' . config('reelforge.ui.app_name'))

@section('content')
@php
    $input = 'w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none';
    $label = 'block text-xs font-medium text-slate-300 mb-1';
    $btn = 'rounded-lg bg-indigo-600 hover:bg-indigo-500 px-5 py-2 text-sm font-medium text-white';
    $b = $brand;
@endphp

<div class="max-w-4xl mx-auto">
    <h1 class="text-lg font-semibold text-white mb-1">Settings</h1>
    <p class="text-xs text-slate-400 mb-4">Customize every part of Reelforge from here. Changes apply immediately.</p>

    <div class="flex flex-wrap gap-1 border-b border-slate-800 mb-5">
        @foreach ($sections as $key => $name)
            <a href="{{ route('settings.index', ['section' => $key]) }}"
               class="px-3.5 py-2 text-sm -mb-px border-b-2 {{ $section === $key ? 'border-indigo-500 text-white font-medium' : 'border-transparent text-slate-400 hover:text-white' }}">
                {{ $name }}
            </a>
        @endforeach
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900 p-6">
        <form action="{{ route('settings.update') }}" method="POST" class="space-y-5">
            @csrf
            <input type="hidden" name="section" value="{{ $section }}">

            {{-- PIPELINE --}}
            @if ($section === 'pipeline')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}">TTS Driver</label>
                        <select name="tts_driver" class="{{ $input }}">
                            <option value="edge" @selected($cfg['tts']['driver'] === 'edge')>Edge TTS (edge-tts)</option>
                            <option value="dummy" @selected($cfg['tts']['driver'] === 'dummy')>Dummy (silent WAV)</option>
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">TTS Voice</label>
                        <input name="tts_voice" value="{{ old('tts_voice', $cfg['tts']['voice']) }}" required class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Image Driver</label>
                        <select name="image_driver" class="{{ $input }}">
                            <option value="agent" @selected($cfg['image']['driver'] === 'agent')>Antigravity Agent (Nano Banana — no external API)</option>
                            <option value="dummy" @selected($cfg['image']['driver'] === 'dummy')>Dummy (local SVG)</option>
                            <option value="cloudflare" @selected($cfg['image']['driver'] === 'cloudflare')>Cloudflare Workers AI</option>
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">Render Driver</label>
                        <select name="render_driver" class="{{ $input }}">
                            <option value="remotion" @selected($cfg['render']['driver'] === 'remotion')>Remotion</option>
                            <option value="ffmpeg" @selected($cfg['render']['driver'] === 'ffmpeg')>FFmpeg</option>
                            <option value="dummy" @selected($cfg['render']['driver'] === 'dummy')>Dummy (stub MP4)</option>
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">YouTube Driver</label>
                        <select name="youtube_driver" class="{{ $input }}">
                            <option value="stub" @selected($cfg['youtube']['driver'] === 'stub')>Stub (test ID)</option>
                            <option value="api" @selected($cfg['youtube']['driver'] === 'api')>YouTube Data API (private)</option>
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">Captions from audio (speech recognition)</label>
                        <select name="transcribe_driver" class="{{ $input }}">
                            <option value="estimate" @selected($cfg['transcribe']['driver'] === 'estimate')>Estimate from script (local, no API)</option>
                            <option value="whisper" @selected($cfg['transcribe']['driver'] === 'whisper')>Local Whisper CLI</option>
                            <option value="cloudflare" @selected($cfg['transcribe']['driver'] === 'cloudflare')>Cloudflare Whisper (uses your CF keys)</option>
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">Worker Lease (seconds)</label>
                        <input type="number" name="lease_seconds" min="30" max="3600" value="{{ old('lease_seconds', $cfg['lease_seconds']) }}" required class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Cleanup after (days)</label>
                        <input type="number" name="cleanup_days" min="1" max="365" value="{{ old('cleanup_days', $cfg['cleanup_days']) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Remotion Concurrency</label>
                        <input type="number" name="remotion_concurrency" min="1" max="16" value="{{ old('remotion_concurrency', $cfg['render']['concurrency']) }}" class="{{ $input }}">
                    </div>
                </div>

            {{-- FORMATS --}}
            @elseif ($section === 'formats')
                <p class="text-xs text-slate-400">Controls resolution, max runtime and scene count the script linter enforces. Aspect ratio is derived from width &times; height.</p>
                @foreach ($formats as $type => $f)
                    <div class="rounded-lg border border-slate-800 bg-slate-950 p-4">
                        <div class="flex items-center justify-between mb-3">
                            <span class="font-mono text-sm text-indigo-300 uppercase">{{ $type }}</span>
                            <span class="text-xs text-slate-500">current ratio {{ $f['ratio'] }}</span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-6 gap-3">
                            <div class="col-span-2">
                                <label class="{{ $label }}">Label</label>
                                <input name="formats[{{ $type }}][label]" value="{{ $f['label'] ?? $type }}" required class="{{ $input }}">
                            </div>
                            <div>
                                <label class="{{ $label }}">Width</label>
                                <input type="number" name="formats[{{ $type }}][width]" value="{{ $f['width'] }}" required class="{{ $input }}">
                            </div>
                            <div>
                                <label class="{{ $label }}">Height</label>
                                <input type="number" name="formats[{{ $type }}][height]" value="{{ $f['height'] }}" required class="{{ $input }}">
                            </div>
                            <div>
                                <label class="{{ $label }}">Max sec</label>
                                <input type="number" name="formats[{{ $type }}][max_seconds]" value="{{ $f['max_seconds'] }}" required class="{{ $input }}">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="{{ $label }}">Min sc.</label>
                                    <input type="number" name="formats[{{ $type }}][scenes_min]" value="{{ $f['scenes'][0] }}" required class="{{ $input }}">
                                </div>
                                <div>
                                    <label class="{{ $label }}">Max sc.</label>
                                    <input type="number" name="formats[{{ $type }}][scenes_max]" value="{{ $f['scenes'][1] }}" required class="{{ $input }}">
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach

            {{-- BRAND --}}
            @elseif ($section === 'brand')
                <p class="text-xs text-slate-400">Saved to <code>brand.json</code>. Antigravity and the renderer read it on every task.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label class="{{ $label }}">Brand Name</label>
                        <input name="name" value="{{ old('name', $b['name'] ?? 'Reelforge') }}" required class="{{ $input }}">
                    </div>
                    @foreach (['primary' => 'Primary', 'accent' => 'Accent', 'background' => 'Background', 'text' => 'Text'] as $ck => $cl)
                        <div>
                            <label class="{{ $label }}">{{ $cl }} color</label>
                            <div class="flex gap-2">
                                <input type="color" value="{{ $b['colors'][$ck] ?? '#000000' }}" oninput="this.nextElementSibling.value=this.value" class="h-9 w-12 rounded bg-slate-950 border border-slate-700">
                                <input name="color_{{ $ck }}" value="{{ old('color_'.$ck, $b['colors'][$ck] ?? '#000000') }}" required pattern="#[0-9a-fA-F]{6}" class="{{ $input }}">
                            </div>
                        </div>
                    @endforeach
                    <div>
                        <label class="{{ $label }}">Heading font</label>
                        <input name="font_heading" value="{{ old('font_heading', $b['fonts']['heading'] ?? 'Inter') }}" required class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Caption font</label>
                        <input name="font_captions" value="{{ old('font_captions', $b['fonts']['captions'] ?? 'Montserrat') }}" required class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Voice</label>
                        <input name="voice" value="{{ old('voice', $b['voice']['voice'] ?? 'en-US-AndrewNeural') }}" required class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Voice rate (e.g. +0%, -10%)</label>
                        <input name="rate" value="{{ old('rate', $b['voice']['rate'] ?? '+0%') }}" required class="{{ $input }}">
                    </div>
                </div>

            {{-- STYLE GUIDE --}}
            @elseif ($section === 'style')
                <p class="text-xs text-slate-400">Saved to <code>STYLE.md</code>. This is the instruction set the AI agent follows when writing scripts.</p>
                <textarea name="style" rows="14" required class="{{ $input }} font-mono text-xs">{{ old('style', $style) }}</textarea>

                <div>
                    <label class="{{ $label }}">Global custom prompt for the AI agent <span class="text-slate-500">(added to every job)</span></label>
                    <textarea name="agent_instructions" rows="3" placeholder="e.g. Always write in simple English. Never mention competitors." class="{{ $input }}">{{ old('agent_instructions', $cfg['prompts']['agent_instructions']) }}</textarea>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}">Image prompt prefix</label>
                        <input name="image_prefix" value="{{ old('image_prefix', $cfg['prompts']['image_prefix']) }}" placeholder="e.g. cinematic, 4k," class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Image prompt suffix</label>
                        <input name="image_suffix" value="{{ old('image_suffix', $cfg['prompts']['image_suffix']) }}" placeholder="e.g. dark moody lighting, no text" class="{{ $input }}">
                    </div>
                </div>
                <p class="text-xs text-slate-500">Image prefix/suffix wrap every scene's visual prompt when images are generated. Existing images are only re-made for scenes whose text changes.</p>

            {{-- INTEGRATIONS --}}
            @elseif ($section === 'integrations')
                <p class="text-xs text-slate-400">Secrets are never shown. Leave a secret field blank to keep its current value.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}">Cloudflare Account ID</label>
                        <input name="cloudflare_account_id" value="{{ old('cloudflare_account_id', $cfg['image']['cloudflare_account_id']) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Cloudflare API Token {!! $secretSet['cloudflare_api_token'] ? '<span class="text-emerald-400">(set)</span>' : '<span class="text-slate-500">(not set)</span>' !!}</label>
                        <input type="password" name="cloudflare_api_token" autocomplete="off" placeholder="••••••••" class="{{ $input }}">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="{{ $label }}">Cloudflare Image Model</label>
                        <input name="cloudflare_model" value="{{ old('cloudflare_model', $cfg['image']['cloudflare_model']) }}" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">REST API Token {!! $secretSet['api_token'] ? '<span class="text-emerald-400">(set)</span>' : '<span class="text-slate-500">(API disabled)</span>' !!}</label>
                        <input type="password" name="api_token" autocomplete="off" placeholder="enter new token to replace" class="{{ $input }}">
                        <label class="mt-1.5 flex items-center gap-2 text-xs text-slate-400">
                            <input type="checkbox" name="clear_api_token" value="1" class="rounded border-slate-700 bg-slate-900"> Disable API (clear token)
                        </label>
                    </div>
                    <div>
                        <label class="{{ $label }}">YouTube Access Token {!! $secretSet['youtube_access_token'] ? '<span class="text-emerald-400">(set)</span>' : '<span class="text-slate-500">(not set)</span>' !!}</label>
                        <input type="password" name="youtube_access_token" autocomplete="off" placeholder="••••••••" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Webhook URL</label>
                        <input type="url" name="webhook_url" value="{{ old('webhook_url', $cfg['webhook']['url']) }}" placeholder="https://..." class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Webhook Secret {!! $secretSet['webhook_secret'] ? '<span class="text-emerald-400">(set)</span>' : '' !!}</label>
                        <input type="password" name="webhook_secret" autocomplete="off" placeholder="••••••••" class="{{ $input }}">
                    </div>
                </div>

            {{-- APPEARANCE --}}
            @else
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="{{ $label }}">App Name</label>
                        <input name="app_name" value="{{ old('app_name', $cfg['ui']['app_name']) }}" required class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Accent Color</label>
                        <div class="flex gap-2">
                            <input type="color" value="{{ $cfg['ui']['accent'] }}" oninput="this.nextElementSibling.value=this.value" class="h-9 w-12 rounded bg-slate-950 border border-slate-700">
                            <input name="accent" value="{{ old('accent', $cfg['ui']['accent']) }}" required pattern="#[0-9a-fA-F]{6}" class="{{ $input }}">
                        </div>
                    </div>
                    <div>
                        <label class="{{ $label }}">Inbox refresh (seconds)</label>
                        <input type="number" name="poll_seconds" min="2" max="120" value="{{ old('poll_seconds', $cfg['ui']['poll_seconds']) }}" required class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Default format for new jobs</label>
                        <select name="default_video_type" class="{{ $input }}">
                            @foreach ($formats as $k => $f)
                                <option value="{{ $k }}" @selected($cfg['defaults']['video_type'] === $k)>{{ $f['label'] ?? $k }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">Backups to keep</label>
                        <input type="number" name="backup_keep" min="1" max="60" value="{{ old('backup_keep', $cfg['backup']['keep']) }}" required class="{{ $input }}">
                    </div>
                </div>
            @endif

            <div class="pt-1">
                <button type="submit" class="{{ $btn }}">Save {{ $sections[$section] }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
