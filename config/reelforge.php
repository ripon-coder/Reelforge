<?php

return [
    'transcribe' => [
        'driver' => env('REELFORGE_TRANSCRIBE_DRIVER', 'estimate'), // estimate | whisper | cloudflare
        'cloudflare_model' => env('REELFORGE_TRANSCRIBE_MODEL', '@cf/openai/whisper-large-v3-turbo'),
        'whisper_binary' => env('REELFORGE_WHISPER_BIN', 'whisper'),
        'whisper_model' => env('REELFORGE_WHISPER_MODEL', 'base'),
    ],

    'prompts' => [
        'agent_instructions' => null, // extra rules for the AI agent on every job
        'image_prefix' => null,       // prepended to every scene image prompt
        'image_suffix' => null,       // appended to every scene image prompt
    ],

    'defaults' => [
        'video_type' => 'short',
        'express' => (bool) env('REELFORGE_EXPRESS_DEFAULT', true),
    ],

    'backup' => [
        'keep' => 7,
    ],

    'ui' => [
        'app_name' => env('REELFORGE_APP_NAME', 'Reelforge'),
        'accent' => '#6366f1',
        'poll_seconds' => 5,
    ],

    'api' => [
        'token' => env('REELFORGE_API_TOKEN'),
    ],

    'webhook' => [
        'url' => env('REELFORGE_WEBHOOK_URL'),
        'secret' => env('REELFORGE_WEBHOOK_SECRET'),
        'events' => ['awaiting_review', 'failed', 'done'],
    ],

    'lease_seconds' => (int) env('REELFORGE_LEASE_SECONDS', 300),
    'cleanup_days' => (int) env('REELFORGE_CLEANUP_DAYS', 7),

    'tts' => [
        'driver' => env('REELFORGE_TTS_DRIVER', 'edge'), // edge | dummy
        'voice' => env('REELFORGE_TTS_VOICE', 'en-US-AndrewNeural'),
        'binary' => env('REELFORGE_EDGE_TTS_BIN', 'edge-tts'),
    ],

    'image' => [
        'driver' => env('REELFORGE_IMAGE_DRIVER', 'agent'), // agent | dummy | cloudflare
        'cloudflare_account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
        'cloudflare_api_token' => env('CLOUDFLARE_API_TOKEN'),
        'cloudflare_model' => env('REELFORGE_CLOUDFLARE_IMAGE_MODEL', '@cf/black-forest-labs/flux-1-schnell'),
    ],

    'render' => [
        'driver' => env('REELFORGE_RENDER_DRIVER', 'remotion'), // remotion | ffmpeg | dummy
        'remotion_dir' => base_path('remotion'),
        'concurrency' => (int) env('REELFORGE_REMOTION_CONCURRENCY', 1),
        'ffmpeg_binary' => env('REELFORGE_FFMPEG_BIN', 'ffmpeg'),
        'ffprobe_binary' => env('REELFORGE_FFPROBE_BIN', 'ffprobe'),
    ],

    'youtube' => [
        'driver' => env('REELFORGE_YOUTUBE_DRIVER', 'stub'), // api | stub
        'access_token' => env('YOUTUBE_ACCESS_TOKEN'),
        'privacy_status' => 'private',
    ],
];
