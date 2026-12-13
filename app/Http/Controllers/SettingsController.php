<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public const SECTIONS = ['pipeline', 'formats', 'brand', 'style', 'integrations', 'appearance'];

    /** Secret config keys: shown masked, blank input keeps the stored value. */
    private const SECRETS = [
        'reelforge.image.cloudflare_api_token' => 'cloudflare_api_token',
        'reelforge.api.token' => 'api_token',
        'reelforge.webhook.secret' => 'webhook_secret',
        'reelforge.youtube.access_token' => 'youtube_access_token',
    ];

    public static function settingsPath(): string
    {
        // Keep tests from touching the user's real saved settings.
        return app()->environment('testing')
            ? storage_path('framework/testing_reelforge_settings.json')
            : storage_path('app/reelforge_settings.json');
    }

    public static function stylePath(): string
    {
        return base_path('STYLE.md');
    }

    public static function brandPath(): string
    {
        return base_path('brand.json');
    }

    public function index(Request $request): View
    {
        $section = in_array($request->query('section'), self::SECTIONS, true)
            ? $request->query('section')
            : 'pipeline';

        $brand = is_file(self::brandPath())
            ? (json_decode((string) file_get_contents(self::brandPath()), true) ?: [])
            : [];

        $secretSet = [];
        foreach (self::SECRETS as $key => $field) {
            $secretSet[$field] = (string) config($key) !== '';
        }

        return view('settings.index', [
            'section' => $section,
            'sections' => [
                'pipeline' => 'Pipeline',
                'formats' => 'Formats',
                'brand' => 'Brand',
                'style' => 'Style Guide',
                'integrations' => 'Integrations',
                'appearance' => 'Appearance',
            ],
            'formats' => config('formats'),
            'brand' => $brand,
            'style' => is_file(self::stylePath()) ? file_get_contents(self::stylePath()) : '',
            'secretSet' => $secretSet,
            'cfg' => config('reelforge'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $section = (string) $request->input('section', 'pipeline');
        abort_unless(in_array($section, self::SECTIONS, true), 422);

        $overrides = match ($section) {
            'pipeline' => $this->pipeline($request),
            'formats' => $this->formats($request),
            'integrations' => $this->integrations($request),
            'appearance' => $this->appearance($request),
            'brand' => $this->brand($request),
            'style' => $this->style($request),
        };

        if (! empty($overrides)) {
            $this->persist($overrides);
        }

        return redirect()->route('settings.index', ['section' => $section])
            ->with('success', ucfirst($section) . ' settings saved.');
    }

    private function persist(array $overrides): void
    {
        $existing = is_file(self::settingsPath())
            ? (json_decode((string) file_get_contents(self::settingsPath()), true) ?: [])
            : [];

        $merged = array_merge($existing, $overrides);

        File::ensureDirectoryExists(dirname(self::settingsPath()));
        file_put_contents(self::settingsPath(), json_encode($merged, JSON_PRETTY_PRINT));

        foreach ($overrides as $key => $value) {
            config()->set($key, $value);
        }
    }

    private function pipeline(Request $request): array
    {
        $v = $request->validate([
            'tts_driver' => ['required', 'in:edge,dummy'],
            'tts_voice' => ['required', 'string', 'max:100'],
            'image_driver' => ['required', 'in:agent,cloudflare,dummy'],
            'render_driver' => ['required', 'in:remotion,ffmpeg,dummy'],
            'youtube_driver' => ['required', 'in:api,stub'],
            'lease_seconds' => ['required', 'integer', 'min:30', 'max:3600'],
            'transcribe_driver' => ['nullable', 'in:cloudflare,whisper,estimate'],
            'cleanup_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'remotion_concurrency' => ['nullable', 'integer', 'min:1', 'max:16'],
        ]);

        $out = [
            'reelforge.tts.driver' => $v['tts_driver'],
            'reelforge.tts.voice' => $v['tts_voice'],
            'reelforge.image.driver' => $v['image_driver'],
            'reelforge.render.driver' => $v['render_driver'],
            'reelforge.youtube.driver' => $v['youtube_driver'],
            'reelforge.lease_seconds' => (int) $v['lease_seconds'],
        ];
        if (! empty($v['transcribe_driver'])) {
            $out['reelforge.transcribe.driver'] = $v['transcribe_driver'];
        }
        if (! empty($v['cleanup_days'])) {
            $out['reelforge.cleanup_days'] = (int) $v['cleanup_days'];
        }
        if (! empty($v['remotion_concurrency'])) {
            $out['reelforge.render.concurrency'] = (int) $v['remotion_concurrency'];
        }

        return $out;
    }

    private function formats(Request $request): array
    {
        $out = [];
        foreach (array_keys(config('formats')) as $type) {
            $v = $request->validate([
                "formats.{$type}.label" => ['required', 'string', 'max:60'],
                "formats.{$type}.width" => ['required', 'integer', 'min:240', 'max:7680'],
                "formats.{$type}.height" => ['required', 'integer', 'min:240', 'max:7680'],
                "formats.{$type}.max_seconds" => ['required', 'integer', 'min:5', 'max:7200'],
                "formats.{$type}.scenes_min" => ['required', 'integer', 'min:1', 'max:500'],
                "formats.{$type}.scenes_max" => ['required', 'integer', 'min:1', 'max:500', "gte:formats.{$type}.scenes_min"],
            ]);

            $f = $v['formats'][$type];
            $out["formats.{$type}"] = [
                'ratio' => $this->ratio((int) $f['width'], (int) $f['height']),
                'width' => (int) $f['width'],
                'height' => (int) $f['height'],
                'max_seconds' => (int) $f['max_seconds'],
                'scenes' => [(int) $f['scenes_min'], (int) $f['scenes_max']],
                'label' => $f['label'],
            ];
        }

        return $out;
    }

    private function ratio(int $w, int $h): string
    {
        $g = $this->gcd($w, $h);

        return ($w / $g) . ':' . ($h / $g);
    }

    private function gcd(int $a, int $b): int
    {
        return $b === 0 ? $a : $this->gcd($b, $a % $b);
    }

    private function integrations(Request $request): array
    {
        $v = $request->validate([
            'cloudflare_account_id' => ['nullable', 'string', 'max:100'],
            'cloudflare_model' => ['nullable', 'string', 'max:200'],
            'cloudflare_api_token' => ['nullable', 'string', 'max:500'],
            'api_token' => ['nullable', 'string', 'max:200'],
            'webhook_url' => ['nullable', 'url', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:200'],
            'youtube_access_token' => ['nullable', 'string', 'max:2000'],
        ]);

        $out = [
            'reelforge.image.cloudflare_account_id' => $v['cloudflare_account_id'] ?? null,
            'reelforge.webhook.url' => $v['webhook_url'] ?? null,
        ];
        if (! empty($v['cloudflare_model'])) {
            $out['reelforge.image.cloudflare_model'] = $v['cloudflare_model'];
        }

        foreach (self::SECRETS as $key => $field) {
            if (! empty($v[$field])) {
                $out[$key] = $v[$field]; // blank = keep current
            }
        }
        if ($request->boolean('clear_api_token')) {
            $out['reelforge.api.token'] = null;
        }

        return $out;
    }

    private function appearance(Request $request): array
    {
        $v = $request->validate([
            'app_name' => ['required', 'string', 'max:40'],
            'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'poll_seconds' => ['required', 'integer', 'min:2', 'max:120'],
            'default_video_type' => ['required', 'in:reel,short,tiktok,long'],
            'backup_keep' => ['required', 'integer', 'min:1', 'max:60'],
        ]);

        return [
            'reelforge.defaults.video_type' => $v['default_video_type'],
            'reelforge.backup.keep' => (int) $v['backup_keep'],
            'reelforge.ui.app_name' => $v['app_name'],
            'reelforge.ui.accent' => $v['accent'],
            'reelforge.ui.poll_seconds' => (int) $v['poll_seconds'],
        ];
    }

    private function brand(Request $request): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'color_primary' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'color_accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'color_background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'color_text' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'font_heading' => ['required', 'string', 'max:60'],
            'font_captions' => ['required', 'string', 'max:60'],
            'voice' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'regex:/^[+-]\d{1,3}%$/'],
        ]);

        $brand = [
            'name' => $v['name'],
            'colors' => [
                'primary' => $v['color_primary'],
                'accent' => $v['color_accent'],
                'background' => $v['color_background'],
                'text' => $v['color_text'],
            ],
            'fonts' => ['heading' => $v['font_heading'], 'captions' => $v['font_captions']],
            'voice' => ['provider' => 'edge-tts', 'voice' => $v['voice'], 'rate' => $v['rate']],
        ];

        file_put_contents(self::brandPath(), json_encode($brand, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        return [];
    }

    private function style(Request $request): array
    {
        $v = $request->validate([
            'style' => ['required', 'string', 'max:50000'],
            'agent_instructions' => ['nullable', 'string', 'max:5000'],
            'image_prefix' => ['nullable', 'string', 'max:500'],
            'image_suffix' => ['nullable', 'string', 'max:500'],
        ]);

        file_put_contents(self::stylePath(), str_replace("\r\n", "\n", $v['style']));

        $out = [];
        foreach (['agent_instructions', 'image_prefix', 'image_suffix'] as $k) {
            if ($request->has($k)) {
                $out["reelforge.prompts.{$k}"] = $v[$k] ?? null;
            }
        }

        return $out;
    }
}
