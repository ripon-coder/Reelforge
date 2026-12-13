# Reelforge

> A review-first video automation tool. AI writes and builds your videos; you approve every stage before anything is published.

Reelforge runs **locally on your own PC**, turning a topic into a finished video through explicit human-approval checkpoints. It supports **Instagram Reels**, **YouTube Shorts**, **TikTok**, and **long-form YouTube videos**. Nothing moves forward until you approve it.

For the full software specification, database schema, reliability design, and roadmap, see [REELFORGE.md](REELFORGE.md).

---

## Key Features

- **Review-first workflow:** Every stage pauses at `awaiting_review` for your approval or revision comments.
- **Targeted scene regeneration:** Comment on a single scene and only that scene is regenerated; unchanged scenes are skipped via `sha1(narration + prompt)` content hashing.
- **Crash-recoverable state machine:** Job state transitions are validated through the `Job` model with DB transactions (`lockForUpdate()`), worker leases (`locked_by`, `lease_expires_at`), and an append-only `events` audit log.
- **Multi-format & multi-platform:** Supports vertical short-form (`reel`, `short`, `tiktok` at 9:16) and long-form (`long` at 16:9, chapter-grouped) with per-target exports and metadata.
- **Local & simple:** Runs on one local machine with plain Laravel, Blade, Alpine.js, Tailwind CSS, MySQL, Remotion, and FFmpeg—no cloud servers or separate API required.

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | Laravel (PHP 8.2+) |
| Database | MySQL |
| UI | Blade + Alpine.js + Tailwind CSS |
| Queue | Laravel Queue (`database` driver) |
| Video Render | Remotion (Node.js) + FFmpeg |
| Voice (TTS) | Edge TTS (or any TTS script) |
| Script Writer | Claude / Antigravity (via Artisan commands) |
| Publishing | YouTube Data API (uploads as private) + manual export/copy-caption flow for Reels & TikTok |

## Supported Formats

Configured in `config/formats.php`:

| Video Type | Aspect Ratio | Typical Length | Scenes | Main Target |
|---|---|---|---|---|
| `reel` | 9:16 (1080x1920) | 15–90 s | 5–10 | Instagram Reels |
| `short` | 9:16 (1080x1920) | up to 60 s | 5–10 | YouTube Shorts |
| `tiktok` | 9:16 (1080x1920) | 20–60 s | 5–10 | TikTok |
| `long` | 16:9 (1920x1080) | 5–20 min | 20–80 (chapters) | YouTube |

## Pipeline & Architecture

Every video is a **job** that progresses through four stages, pausing after each for your review:

1. **`script`** (Claude / Antigravity) — Generates scenes, narration, and visual prompts (for `long` videos, an outline is approved first).
2. **`assets`** (Queue workers) — Runs TTS and image/video generation (`audio/scene_N.mp3`, `assets/scene_N.*`).
3. **`render`** (Remotion + FFmpeg) — Renders `out.mp4`, `thumbnail.png`, and per-platform exports in `storage/app/jobs/<job-id>/exports/` (chunked per chapter for `long` videos).
4. **`upload`** (Queue workers) — Uploads to YouTube as **private** and prepares export files, captions, and hashtags for Reels/TikTok.

### AI Agent Integration

The AI agent interacts directly through Artisan commands—no HTTP API or MCP server needed:

```bash
# Fetch the next available task (JSON with scenes, unresolved comments, style guide)
php artisan reelforge:next --stage=script

# Submit the generated output (validates, saves, and moves job to awaiting_review)
php artisan reelforge:submit {job-id} script.json
```

## Getting Started

### Requirements

- PHP 8.2+ and Composer
- MySQL
- Node.js 20+
- FFmpeg (available in `PATH`)
- Python (only if your TTS tool requires it)

### Installation

```bash
composer install
cp .env.example .env
php artisan key:generate
# Configure DB_* and API keys in .env
php artisan migrate
npm install
cd remotion && npm install && cd ..
```

### Running Locally

**One command starts everything** (migrations, web server, queue worker, scheduler):

```bash
php artisan reelforge:run      # or: composer start
```

Or run the pieces manually in separate terminals:

```bash
php artisan serve --host=127.0.0.1     # Web UI (bind to localhost only)
php artisan queue:work --tries=1       # Background workers
php artisan schedule:work              # Lease recovery & cleanup
npm run dev                            # Vite / Tailwind CSS
```

Then open `http://127.0.0.1:8000`.

> **Low-RAM tips:** Run only one queue worker, keep Remotion `--concurrency=1`, close browser tabs with large previews during renders, and render long-form videos one chapter at a time.

## Project Layout

```text
reelforge/
├── app/
│   ├── Console/Commands/    # reelforge:next, reelforge:submit
│   ├── Http/Controllers/
│   ├── Jobs/                # GenerateAssets, RenderVideo, UploadVideo
│   └── Models/Job.php       # Job state machine & transition rules
├── config/formats.php       # Format presets (reel, short, tiktok, long)
├── remotion/                # Node project with compositions per video type
├── resources/views/         # Blade + Alpine.js review UI
├── storage/app/jobs/        # Per-job audio, assets, out.mp4, exports/, thumbnail.png
├── STYLE.md                 # Style guide for the AI agent
├── brand.json               # Colors, fonts, voice settings
└── REELFORGE.md             # Full software documentation
```

## License

This project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
