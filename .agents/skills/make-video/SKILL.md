---
name: make-video
description: Create, revise, or finish a Reelforge video end-to-end using only Antigravity (no Cloudflare, Claude, or external LLM/image APIs). Activate whenever the user asks to make/create/generate a video, short, reel, TikTok, or says /make-video, or asks to process/revise a queued Reelforge job.
---

# Make Video (Antigravity-Only Pipeline)

Reelforge runs 100% through Antigravity + local tools (`edge-tts`, `Remotion`/`FFmpeg`). Do not configure or call Cloudflare, Claude, or external LLM/image APIs.

## End-to-End Procedure

### 1. Create & Claim (or Claim an Existing Queued/Revision Job)

- **New video from a topic:**
  ```powershell
  php artisan reelforge:make "<topic>" --type=short --express
  ```
  - `--type`: `short` (default), `reel`, `tiktok`, or `long`.
  - Add `--prompt="<extra instructions>"` if the user gave tone/audience/hook instructions.
  - Omit `--express` only if the user explicitly wants to review every intermediate stage (`script` -> `assets` -> `render`) instead of jumping straight to the finished video.

- **Existing queued or `needs_revision` job from the Web UI:**
  ```powershell
  php artisan reelforge:next --stage=script
  ```

Read the printed JSON payload carefully (`job`, `format_preset`, `style_guide`, `brand`, `custom_prompt`, `reference`, and `unresolved_comments`).

### 2. Write & Submit the Script JSON

Write the script JSON to `storage/app/jobs/<job-id>/script.json` following every constraint in `format_preset`:
- Scene count MUST be within `format_preset.scenes` (`[min, max]`, e.g. 5–10 for `short`/`reel`/`tiktok`).
- Total narration word count MUST keep `ceil(words / 2.5) <= format_preset.max_seconds`.
- On revisions, preserve `id`, `narration`, and `prompt` verbatim for scenes you did not change so content hashing skips regenerating them.

Required JSON shape:
```json
{
  "video_type": "short",
  "chapters": [
    {
      "id": "ch_01",
      "title": "Main",
      "scenes": [
        {
          "id": "scene_01",
          "narration": "Spoken hook line for scene one.",
          "prompt": "Detailed visual description for image generation, matching format aspect ratio, no text overlay."
        }
      ]
    }
  ],
  "metadata": {
    "title": "Punchy Video Title",
    "caption": "Engaging post caption.",
    "hashtags": ["#tag1", "#tag2", "#tag3"]
  }
}
```

Submit it:
```powershell
php artisan reelforge:submit <job-id> storage/app/jobs/<job-id>/script.json
```

### 3. Generate Scene Images with Antigravity (`image-generator`)

 When `reelforge.image.driver` is `agent` (the default), list scenes needing images:
```powershell
php artisan reelforge:images <job-id>
```

For each item in `images`:
1. Invoke the `image-generator` subagent (Nano Banana) with the item's `prompt` and `aspect_ratio` (`9:16` vertical for `short`/`reel`/`tiktok`, `16:9` landscape for `long`), asking it to save or return the generated PNG. You can invoke multiple `image-generator` subagents in parallel across scenes for speed.
2. Copy/move each generated image file to the exact `save_to` path (`storage/app/jobs/<job-id>/assets/<scene_key>.png`).

Then adopt the images:
```powershell
php artisan reelforge:images <job-id> --adopt
```
In Express mode, `--adopt` automatically approves the script stage and dispatches `GenerateAssets`.

### 4. Drain the Local Queue (TTS + Video Render)

Run the queue until empty so `GenerateAssets` (`edge-tts` audio) and `RenderVideo` (`Remotion` / `FFmpeg`) finish even if `reelforge:run` is not running in another terminal:
```powershell
php artisan queue:work --stop-when-empty --tries=1
```

### 5. Report Ready for Final Review

Check the job status (`storage/app/jobs/<job-id>/out.mp4`) and give the user:
- The rendered video path (`storage/app/jobs/<job-id>/out.mp4`) and per-platform exports (`storage/app/jobs/<job-id>/exports/`).
- The Web UI review link: `http://127.0.0.1:8000/jobs/<job-id>` (remind them they can start the UI anytime with `php artisan reelforge:run`).
