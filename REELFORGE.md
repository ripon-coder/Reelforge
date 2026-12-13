# Reelforge

> A review-first video automation tool. AI writes and builds your videos; you approve every stage before anything is published.

Reelforge runs **locally on your own PC**. It turns a topic into a finished video through approval checkpoints. It supports **Instagram Reels, YouTube Shorts, TikTok, and long-form YouTube videos**. Nothing moves forward until you say so.

---

## 1. Goals

- **You stay in control.** Every stage pauses for review.
- **Fix only what is wrong.** Comment on one scene and only that scene is regenerated.
- **Never lose progress.** Crashes, restarts, and power cuts must be recoverable.
- **Save time and money.** Unchanged scenes are never regenerated (content hashing).
- **Simple to run.** One local machine, no cloud servers, no paid hosting.
- **Simple to maintain.** Plain Laravel, Blade, MySQL. No separate API, no React.

## 2. Tech Stack

| Layer | Choice |
|---|---|
| Backend | Laravel (PHP) |
| Database | MySQL |
| UI | Blade + Alpine.js + Tailwind CSS |
| Background work | Laravel Queue (database driver) |
| Video render | Remotion (Node) + FFmpeg |
| Voice (TTS) | Edge TTS or any TTS script |
| Script writer | Claude / Antigravity (via Artisan commands) |
| Publishing | YouTube Data API (upload as private) |

## 3. Supported Formats

Each job has a `video_type` that selects a preset. The preset controls aspect ratio, length, scene count, and how the video is published.

| Video type | Ratio | Typical length | Scenes | Main target |
|---|---|---|---|---|
| `reel` | 9:16 | 15-90 s | 5-10 | Instagram Reels |
| `short` | 9:16 | up to 60 s | 5-10 | YouTube Shorts |
| `tiktok` | 9:16 | 20-60 s | 5-10 | TikTok |
| `long` | 16:9 | 5-20 min | 20-80 (grouped in chapters) | YouTube |

A single vertical script can be rendered once and exported for Reels, Shorts, and TikTok. Only small differences (caption style, safe areas, length limit, hashtags) change per platform.

### Presets (`config/formats.php`)

```php
return [
  'reel'  => ['ratio' => '9:16', 'width' => 1080, 'height' => 1920, 'max_seconds' => 90,  'scenes' => [5, 10]],
  'short' => ['ratio' => '9:16', 'width' => 1080, 'height' => 1920, 'max_seconds' => 60,  'scenes' => [5, 10]],
  'tiktok'=> ['ratio' => '9:16', 'width' => 1080, 'height' => 1920, 'max_seconds' => 60,  'scenes' => [5, 10]],
  'long'  => ['ratio' => '16:9', 'width' => 1920, 'height' => 1080, 'max_seconds' => 1200,'scenes' => [20, 80]],
];
```

The script linter uses these limits (scene count, estimated runtime) before sending a script to review.

### Short-form vs long-form differences

| Area | Short-form (reel, short, tiktok) | Long-form (`long`) |
|---|---|---|
| Script | One pass, strong hook in the first 2 seconds | **Outline approval first**, then script per chapter |
| Review | All scenes on one page | Scenes grouped by chapter; approve chapter by chapter |
| Assets | A few images/clips per video | Many assets; reuse and cache aggressively |
| Render | One composition | Render in chunks (per chapter), then join with FFmpeg |
| Captions | Large, centered, word-by-word | Standard subtitles at the bottom |
| Metadata | Short title, hashtags | Title, description, tags, chapters, thumbnail |
| RAM use | Moderate | High; render chapters one at a time |

### Multi-platform export

After the `render` stage is approved, the job can produce one output per target platform:

```
storage/app/jobs/<job-id>/
  out.mp4                  # main render
  exports/
    reel.mp4               # same video, platform-specific tweaks if needed
    short.mp4
    tiktok.mp4
  thumbnail.png
  metadata.json            # per-platform title, caption, hashtags
```

Each job has a `targets` list (for example `["short", "reel", "tiktok"]`), and the upload stage works through it.

### Publishing per platform

| Platform | Method |
|---|---|
| YouTube (Shorts and long) | YouTube Data API, uploaded as **private** |
| Instagram Reels | Instagram Graph API (needs a Business/Creator account and app setup), **or** export the file and upload manually |
| TikTok | TikTok Content Posting API (needs app approval), **or** export the file and upload manually |

Instagram and TikTok APIs have extra requirements and review steps. Start with **YouTube upload automated** and **manual upload for Reels and TikTok** (Reelforge prepares the file, caption, and hashtags and shows a **Copy caption** and **Download video** button). Add the other APIs later if you need them.

A per-target status is stored in `job_targets` (`pending`, `exported`, `uploaded`, `published`, `failed`).

## 4. Architecture

```
Browser (Blade + Alpine + Tailwind)
            |
Laravel (controllers + Artisan commands)  <-- same Job model, same rules
            |
   MySQL  +  storage/jobs/<job-id>/ (media files)
            |
Queue workers --> TTS, images, Remotion, FFmpeg, YouTube upload

Claude / Antigravity --> php artisan reelforge:next / reelforge:submit
```

**Core rule:** nobody edits job state directly. The browser, the AI agent, and the workers all go through the `Job` model, which validates every move.

## 5. The Pipeline

Each video is a **job** that moves through four stages:

| Stage | Who runs it | Output | Next |
|---|---|---|---|
| `script` | Claude / Antigravity | scenes, narration, visual prompts | `awaiting_review` |
| `assets` | TTS + image/video scripts | `audio/scene_N.mp3`, `assets/scene_N.*` | `awaiting_review` |
| `render` | Remotion + FFmpeg | `out.mp4`, `thumbnail.png`, per-platform exports | `awaiting_review` |
| `upload` | Upload script per target | `youtube_id` (private); export files and captions for other platforms | `done` |

After each stage the job waits for you. You either **Approve** (go to the next stage) or **Send back** with scene comments.

## 6. Job Status

| Status | Meaning |
|---|---|
| `queued` | Waiting for a worker or agent |
| `running` | Someone is working on it (has a lease) |
| `awaiting_review` | Waiting for your decision |
| `needs_revision` | You sent it back with comments |
| `failed` | An error happened; you can retry |

### Allowed transitions

```
queued          -> running
running         -> awaiting_review | failed | queued (lease expired)
awaiting_review -> queued (approve) | needs_revision (send back)
needs_revision  -> running
failed          -> queued (retry)
```

Any other transition is rejected. This protects against double clicks and race conditions.

`done` means **uploaded as private**. Publishing is a separate manual action.

## 7. Database Schema

```sql
jobs(
  id, title, video_type, format, stage, status, revision,
  locked_by, lease_expires_at, error, attempts,
  created_at, updated_at
)

job_targets(
  id, job_id, platform, status, external_id, caption, hashtags, exported_path
)

chapters(id, job_id, position, title, summary)   -- used by long videos

scenes(
  id, job_id, chapter_id, scene_key, position, narration, prompt,
  hash, approved, revision, audio_path, image_path
)

comments(
  id, job_id, scene_id, text, resolved, revision, created_at
)

events(
  id, job_id, from_status, to_status, actor, created_at
)

ideas(id, topic, score, status, job_id)

stats(id, job_id, youtube_id, views, avg_view_duration, fetched_at)
```

- Media files stay on disk. The database stores paths and hashes only.
- `events` is an append-only history of every transition (who, from, to, when).

## 8. Folder Layout

```
reelforge/
  app/
    Models/Job.php            # state machine lives here
    Console/Commands/         # reelforge:next, reelforge:submit
    Jobs/                     # queue jobs: GenerateAssets, RenderVideo, UploadVideo
    Http/Controllers/
  resources/views/            # Blade pages
  storage/app/jobs/<job-id>/
    audio/
    assets/
    out.mp4
    exports/                  # reel.mp4, short.mp4, tiktok.mp4
    thumbnail.png
  config/formats.php          # format presets
  remotion/                   # Node project: one composition per video type
  STYLE.md                    # style guide for the AI agent
  brand.json                  # colors, fonts, voice settings
  REELFORGE.md                # this file
```

## 9. How the AI Agent Connects

No HTTP API and no MCP server are needed. Claude or Antigravity runs shell commands:

```bash
# Get the next task (prints JSON: scenes, unresolved comments, style guide)
php artisan reelforge:next --stage=script

# Submit the result (validates, saves, moves job to awaiting_review)
php artisan reelforge:submit {job-id} script.json
```

The commands use the same `Job` model methods as the web UI, so the same rules apply everywhere.

### Script format (`script.json`)

```json
{
  "video_type": "short",
  "chapters": [
    {
      "id": "ch_01",
      "title": "Hook",
      "scenes": [
        {
          "id": "scene_01",
          "narration": "Text to be spoken.",
          "prompt": "Visual description for image/video generation."
        }
      ]
    }
  ],
  "metadata": {
    "title": "Video title",
    "caption": "Caption for social platforms",
    "hashtags": ["#example"]
  }
}
```

For short-form videos there is usually a single chapter. For `long` videos the agent first returns an **outline** (chapters and summaries) for your approval, then writes the scenes chapter by chapter.

During a revision, the agent receives only the unresolved comments and should change **only the scenes mentioned**.

## 10. Review UI

- **Inbox:** all jobs with colored status badges. Jobs in `awaiting_review` are highlighted.
- **Job review page:** one card per scene with narration, audio player, image or video preview, and a comment box.
- **Chapter grouping:** for long videos, scenes are grouped by chapter and can be approved per chapter.
- **Platform panel:** after render, shows each target with **Download video**, **Copy caption**, and its upload status.
- **Sticky action bar:** **Approve & run next** and **Send back to agent** always visible.
- **Live refresh:** the inbox refreshes every few seconds with Alpine (no WebSockets needed).

### Suggested shortcuts

`A` approve scene, `C` comment, `J` / `K` next / previous scene.

## 11. Reliability Features

1. **Leases.** A running job has `locked_by` and `lease_expires_at`. If a worker dies, the lease expires and the job returns to `queued`. A scheduled command checks this every minute.
2. **Transactions.** Claiming a job uses `lockForUpdate()` inside a DB transaction so two workers never take the same job.
3. **Validated approvals.** `approve` only works when status is `awaiting_review`.
4. **Content hashing.** `sha1(narration + prompt)` per scene. If the hash is unchanged and the output file exists, skip regeneration.
5. **Failure state.** Errors are stored in `error` and `attempts`; the UI offers **Retry**.
6. **Output validation.** Before accepting a stage, check that files exist and are not empty (audio duration > 0, correct image size).
7. **Script linting.** On submit, check scene count, narration length, missing prompts, and estimated runtime. Failures go straight back with automatic comments.

## 12. Running on Your Local PC

### Requirements

- PHP 8.2+ and Composer
- MySQL
- Node.js 20+
- FFmpeg (in your PATH)
- Python (only if your TTS tool needs it)

### Install

```bash
composer install
cp .env.example .env
php artisan key:generate
# set DB_* values in .env
php artisan migrate
npm install
cd remotion && npm install && cd ..
```

### Run (use separate terminals)

```bash
php artisan serve --host=127.0.0.1     # web app
php artisan queue:work --tries=1       # background workers
php artisan schedule:work              # lease recovery, cleanup
npm run dev                            # Tailwind / Vite (development)
```

Open `http://127.0.0.1:8000`.

### Tips for a low-RAM machine

- Run **one queue worker** only.
- Keep Remotion render concurrency low (for example `--concurrency=1`).
- Close the browser tab with large previews while rendering.
- Use the low-resolution preview render before the full render.
- For long videos, render **one chapter at a time** and join the parts with FFmpeg. Never render a 15-minute video in one pass on a low-RAM machine.

### Security (local use)

- Bind to `127.0.0.1` so it is not reachable from your network.
- Keep API keys (YouTube, LLM) in `.env`, never in git.
- Add `.env` and `storage/` to `.gitignore`.

## 13. Maintenance

- **Cleanup.** Delete intermediate files (scene images, raw audio) a few days after a job is `done`. Keep `out.mp4` and the database rows.
- **Backups.** Dump MySQL nightly (`mysqldump`) and keep a copy of `storage/app/jobs` for jobs you care about. Media can be regenerated; the database cannot.
- **Logs.** Check `storage/logs/laravel.log` and the `events` table to see why a job is stuck.

## 14. Roadmap Ideas

**Quality**
- Style guide (`STYLE.md`) and brand file read by the agent on every task
- Feedback log: turn repeated comments into permanent style rules
- Two-pass scripting: outline approval, then full narration
- 3 hook variants per video

**Workflow**
- Idea backlog with scoring and batch generation
- Per-scene approval and version history with revert
- Preview render at low resolution
- Script diff view for revisions

**Output**
- Auto-adapt a long video into several Shorts (pick the best chapters, re-render in 9:16)
- Multi-format render (9:16 and 16:9) from one script
- Caption files (`.srt` and word-level JSON)
- Translate and re-voice approved videos

**Publishing**
- Generated title, description, tags, and chapters for approval
- Scheduled publish time
- Daily analytics pulled into the `stats` table

**Operations**
- Stuck-job banner and health page
- Nightly backup command

## 15. Build Order

1. Migrations and the `Job` model with transitions
2. Inbox and job review pages (Blade, Alpine, Tailwind)
3. `reelforge:next` and `reelforge:submit` commands
4. Assets worker with hashing
5. Render worker (Remotion + FFmpeg) with the `short` preset first, then `long` with chunked rendering
6. Upload worker (YouTube, private), plus export and copy-caption flow for Reels and TikTok
7. Lease recovery, cleanup, and backups
8. Quality features from the roadmap

## 16. Definition of Done

Reelforge is "good software" when:

- A crash or reboot at any point loses no work.
- A comment on one scene regenerates only that scene.
- Nothing is ever published without your approval.
- You can see the full history of every job.
- It starts with a few commands and runs on your normal PC.
