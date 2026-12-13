<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('reelforge.ui.app_name'))</title>
    <style>:root { --rf-accent: {{ config('reelforge.ui.accent', '#6366f1') }}; } [x-cloak] { display: none !important; } .rf-accent-bg { background-color: var(--rf-accent); } .bg-indigo-600 { background-color: var(--rf-accent) !important; } .bg-indigo-600:hover { filter: brightness(1.15); }</style>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen antialiased">
    <header class="border-b border-slate-800 bg-slate-900/80 backdrop-blur sticky top-0 z-30">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between">
            <div class="flex items-center gap-6">
                <a href="{{ route('jobs.index') }}" class="flex items-center gap-2 font-bold text-lg tracking-tight text-white">
                    <span class="inline-block w-2.5 h-2.5 rounded-full rf-accent-bg"></span>
                    {{ config('reelforge.ui.app_name') }}
                </a>
                <nav class="flex items-center gap-4 text-sm">
                    <a href="{{ route('jobs.index') }}" class="{{ request()->routeIs('jobs.*') ? 'text-white font-medium' : 'text-slate-400 hover:text-white' }}">
                        Inbox
                    </a>
                    <a href="{{ route('ideas.index') }}" class="{{ request()->routeIs('ideas.*') ? 'text-white font-medium' : 'text-slate-400 hover:text-white' }}">
                        Ideas
                    </a>
                    <a href="{{ route('health.index') }}" class="{{ request()->routeIs('health.*') ? 'text-white font-medium' : 'text-slate-400 hover:text-white' }}">
                        Health
                    </a>
                    <a href="{{ route('settings.index') }}" class="{{ request()->routeIs('settings.*') ? 'text-white font-medium' : 'text-slate-400 hover:text-white' }}">
                        Settings
                    </a>
                </nav>
            </div>
            <div class="text-xs text-slate-400">
                Review-First Local Video Pipeline
            </div>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 py-6 pb-28">
        @php $attention = app(\App\Services\HealthService::class)->needsAttention(); @endphp
        @if ($attention > 0 && ! request()->routeIs('health.*'))
            <a href="{{ route('health.index') }}" class="mb-4 block rounded-lg border border-amber-500/40 bg-amber-950/40 px-4 py-2.5 text-sm text-amber-200 hover:bg-amber-950/60">
                {{ $attention }} job(s) failed or stuck &mdash; open Health to review.
            </a>
        @endif
        @if (session('success'))
            <div class="mb-4 rounded-lg border border-emerald-500/40 bg-emerald-950/50 px-4 py-3 text-sm text-emerald-200">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-950/50 px-4 py-3 text-sm text-rose-200">
                {{ session('error') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-4 rounded-lg border border-rose-500/40 bg-rose-950/50 px-4 py-3 text-sm text-rose-200">
                <ul class="list-disc list-inside space-y-1">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
