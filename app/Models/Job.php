<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Job extends Model
{
    use HasFactory;

    protected $table = 'reelforge_jobs';

    public const STAGE_SCRIPT = 'script';
    public const STAGE_ASSETS = 'assets';
    public const STAGE_RENDER = 'render';
    public const STAGE_UPLOAD = 'upload';

    public const STAGES = [
        self::STAGE_SCRIPT,
        self::STAGE_ASSETS,
        self::STAGE_RENDER,
        self::STAGE_UPLOAD,
    ];

    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_AWAITING_REVIEW = 'awaiting_review';
    public const STATUS_NEEDS_REVISION = 'needs_revision';
    public const STATUS_FAILED = 'failed';
    public const STATUS_DONE = 'done';

    /**
     * Allowed state transitions per REELFORGE.md Section 6.
     * `running -> done` is allowed at the end of the `upload` stage.
     */
    public const ALLOWED_TRANSITIONS = [
        self::STATUS_QUEUED => [self::STATUS_RUNNING],
        self::STATUS_RUNNING => [
            self::STATUS_AWAITING_REVIEW,
            self::STATUS_FAILED,
            self::STATUS_QUEUED,
            self::STATUS_DONE,
        ],
        self::STATUS_AWAITING_REVIEW => [
            self::STATUS_QUEUED,
            self::STATUS_NEEDS_REVISION,
        ],
        self::STATUS_NEEDS_REVISION => [self::STATUS_RUNNING],
        self::STATUS_FAILED => [self::STATUS_QUEUED],
        self::STATUS_DONE => [],
    ];

    protected $fillable = [
        'title',
        'custom_prompt',
        'reference_url',
        'reference_path',
        'reference_transcript',
        'video_type',
        'format',
        'stage',
        'status',
        'revision',
        'locked_by',
        'lease_expires_at',
        'error',
        'attempts',
        'metadata',
        'outline_approved',
        'voiceover_path',
        'captions_path',
        'voiceover_seconds',
        'express',
    ];

    protected function casts(): array
    {
        return [
            'lease_expires_at' => 'datetime',
            'metadata' => 'array',
            'outline_approved' => 'boolean',
            'express' => 'boolean',
            'revision' => 'integer',
            'attempts' => 'integer',
        ];
    }

    public function targets(): HasMany
    {
        return $this->hasMany(JobTarget::class, 'job_id');
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class, 'job_id')->orderBy('position');
    }

    public function scenes(): HasMany
    {
        return $this->hasMany(Scene::class, 'job_id')->orderBy('position');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'job_id')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'job_id')->orderByDesc('id');
    }

    public function stats(): HasMany
    {
        return $this->hasMany(Stat::class, 'job_id');
    }

    public function formatPreset(): array
    {
        return config("formats.{$this->video_type}", config('formats.short'));
    }

    public function storageDir(string $subpath = ''): string
    {
        $base = storage_path("app/jobs/{$this->id}");

        return $subpath !== '' ? $base . DIRECTORY_SEPARATOR . ltrim($subpath, '/\\') : $base;
    }

    public function nextStage(): ?string
    {
        $idx = array_search($this->stage, self::STAGES, true);
        if ($idx === false || ! isset(self::STAGES[$idx + 1])) {
            return null;
        }

        return self::STAGES[$idx + 1];
    }

    public function canTransitionTo(string $toStatus): bool
    {
        $allowed = self::ALLOWED_TRANSITIONS[$this->status] ?? [];

        return in_array($toStatus, $allowed, true);
    }

    /**
     * Atomically validate and perform a status transition with audit logging.
     */
    public function transitionTo(string $toStatus, string $actor, ?string $note = null, array $attributes = []): self
    {
        return DB::transaction(function () use ($toStatus, $actor, $note, $attributes) {
            /** @var self $locked */
            $locked = self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canTransitionTo($toStatus)) {
                throw new DomainException(
                    "Invalid job transition from '{$locked->status}' to '{$toStatus}' for job #{$locked->id}."
                );
            }

            if ($toStatus === self::STATUS_DONE && $locked->stage !== self::STAGE_UPLOAD) {
                throw new DomainException(
                    "Job #{$locked->id} cannot transition to 'done' from stage '{$locked->stage}'."
                );
            }

            $fromStatus = $locked->status;

            $locked->fill($attributes);
            $locked->status = $toStatus;
            $locked->save();

            Event::create([
                'job_id' => $locked->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'actor' => $actor,
                'note' => $note,
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);

            if (config('reelforge.webhook.url')
                && in_array($toStatus, (array) config('reelforge.webhook.events', []), true)) {
                \App\Jobs\SendWebhook::dispatch($locked->id, $toStatus)->afterCommit();
            }

            return $this;
        });
    }

    /**
     * Atomically claim the next available job for a given stage.
     */
    public static function claimNextForStage(string $stage, string $actor, ?int $leaseSeconds = null): ?self
    {
        $leaseSeconds ??= (int) config('reelforge.lease_seconds', 300);

        return DB::transaction(function () use ($stage, $actor, $leaseSeconds) {
            /** @var self|null $job */
            $job = self::query()
                ->where('stage', $stage)
                ->whereIn('status', [self::STATUS_QUEUED, self::STATUS_NEEDS_REVISION])
                ->orderByRaw("CASE WHEN status = 'needs_revision' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $job) {
                return null;
            }

            $fromStatus = $job->status;
            $job->status = self::STATUS_RUNNING;
            $job->locked_by = $actor;
            $job->lease_expires_at = now()->addSeconds($leaseSeconds);
            $job->attempts = $job->attempts + 1;
            $job->error = null;
            $job->save();

            Event::create([
                'job_id' => $job->id,
                'from_status' => $fromStatus,
                'to_status' => self::STATUS_RUNNING,
                'actor' => $actor,
                'note' => "Claimed for stage '{$stage}'",
            ]);

            return $job;
        });
    }

    /**
     * Claim this specific job instance for execution by a queue worker.
     */
    public function claim(string $actor, ?int $leaseSeconds = null): bool
    {
        $leaseSeconds ??= (int) config('reelforge.lease_seconds', 300);

        return DB::transaction(function () use ($actor, $leaseSeconds) {
            /** @var self|null $locked */
            $locked = self::query()->whereKey($this->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->canTransitionTo(self::STATUS_RUNNING)) {
                return false;
            }

            $fromStatus = $locked->status;
            $locked->status = self::STATUS_RUNNING;
            $locked->locked_by = $actor;
            $locked->lease_expires_at = now()->addSeconds($leaseSeconds);
            $locked->attempts = $locked->attempts + 1;
            $locked->error = null;
            $locked->save();

            Event::create([
                'job_id' => $locked->id,
                'from_status' => $fromStatus,
                'to_status' => self::STATUS_RUNNING,
                'actor' => $actor,
                'note' => "Claimed for stage '{$locked->stage}'",
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /**
     * Approve the current stage and advance to the next stage (queued).
     */
    public function approve(string $actor = 'user'): self
    {
        return DB::transaction(function () use ($actor) {
            /** @var self $locked */
            $locked = self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== self::STATUS_AWAITING_REVIEW) {
                throw new DomainException(
                    "Job #{$locked->id} cannot be approved while status is '{$locked->status}'."
                );
            }

            $nextStage = $locked->nextStage();
            if ($nextStage === null) {
                throw new DomainException("Job #{$locked->id} has no next stage after '{$locked->stage}'.");
            }

            // Mark unresolved comments as resolved upon approval.
            $locked->comments()->where('resolved', false)->update(['resolved' => true]);

            $locked->transitionTo(
                self::STATUS_QUEUED,
                $actor,
                "Approved stage '{$locked->stage}', advancing to '{$nextStage}'",
                [
                    'stage' => $nextStage,
                    'locked_by' => null,
                    'lease_expires_at' => null,
                    'error' => null,
                ]
            );

            $this->setRawAttributes($locked->getAttributes(), true);

            return $this;
        });
    }

    /**
     * Send the job back for revision with comments.
     */
    public function sendBack(string $actor = 'user', ?string $note = null): self
    {
        return $this->transitionTo(
            self::STATUS_NEEDS_REVISION,
            $actor,
            $note ?? "Sent back for revision at stage '{$this->stage}'",
            [
                'revision' => $this->revision + 1,
                'locked_by' => null,
                'lease_expires_at' => null,
            ]
        );
    }

    /**
     * Mark a running job as awaiting_review.
     */
    public function markAwaitingReview(string $actor, ?string $note = null): self
    {
        return $this->transitionTo(
            self::STATUS_AWAITING_REVIEW,
            $actor,
            $note ?? "Completed stage '{$this->stage}'",
            [
                'locked_by' => null,
                'lease_expires_at' => null,
                'error' => null,
            ]
        );
    }

    /**
     * Mark a running job as failed.
     */
    public function markFailed(string $actor, string $error): self
    {
        return $this->transitionTo(
            self::STATUS_FAILED,
            $actor,
            $error,
            [
                'locked_by' => null,
                'lease_expires_at' => null,
                'error' => $error,
            ]
        );
    }

    /**
     * Retry a failed job.
     */
    public function retry(string $actor = 'user'): self
    {
        return $this->transitionTo(
            self::STATUS_QUEUED,
            $actor,
            "Retrying stage '{$this->stage}'",
            [
                'error' => null,
                'locked_by' => null,
                'lease_expires_at' => null,
            ]
        );
    }

    /**
     * Mark an upload-stage running job as done.
     */
    public function markDone(string $actor, ?string $note = null): self
    {
        return $this->transitionTo(
            self::STATUS_DONE,
            $actor,
            $note ?? 'Upload stage completed (uploaded as private / exported)',
            [
                'locked_by' => null,
                'lease_expires_at' => null,
                'error' => null,
            ]
        );
    }

    /**
     * Release all running jobs whose leases have expired.
     */
    public static function releaseExpiredLeases(): int
    {
        $expired = self::query()
            ->where('status', self::STATUS_RUNNING)
            ->whereNotNull('lease_expires_at')
            ->where('lease_expires_at', '<', now())
            ->get();

        $count = 0;
        foreach ($expired as $job) {
            try {
                $job->transitionTo(
                    self::STATUS_QUEUED,
                    'system',
                    'Lease expired; returned to queued',
                    [
                        'locked_by' => null,
                        'lease_expires_at' => null,
                    ]
                );
                $count++;
            } catch (DomainException) {
                // Another worker may have transitioned it concurrently.
            }
        }

        return $count;
    }

    /**
     * Express mode: auto-approve the script and assets stages so the user only
     * reviews the final rendered video. Long-form videos are never auto-approved.
     */
    public function maybeAutoApprove(): void
    {
        $job = $this->fresh();
        if (! $job || ! $job->express || $job->video_type === 'long'
            || $job->status !== self::STATUS_AWAITING_REVIEW
            || ! in_array($job->stage, [self::STAGE_SCRIPT, self::STAGE_ASSETS], true)
            || $job->comments()->where('resolved', false)->exists()) {
            return;
        }

        $job->approve('express');

        match ($job->stage) {
            self::STAGE_ASSETS => \App\Jobs\GenerateAssets::dispatch($job->id),
            self::STAGE_RENDER => \App\Jobs\RenderVideo::dispatch($job->id),
            default => null,
        };
    }}
