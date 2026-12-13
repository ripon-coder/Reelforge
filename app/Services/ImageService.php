<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ImageService
{
    /**
     * Generate an image for the given prompt and save it to $outputPath.
     */
    public function generate(string $prompt, string $outputPath, int $width = 1080, int $height = 1920): void
    {
        File::ensureDirectoryExists(dirname($outputPath));

        $driver = config('reelforge.image.driver', 'agent');

        if ($driver === 'agent') {
            throw new RuntimeException(
                'Waiting for Antigravity to generate scene images (' . basename($outputPath) . '). '
                . 'Ask Antigravity to generate images for this job via `php artisan reelforge:images <job-id>`.'
            );
        }

        if ($driver === 'cloudflare') {
            $accountId = config('reelforge.image.cloudflare_account_id');
            $token = config('reelforge.image.cloudflare_api_token');
            $model = config('reelforge.image.cloudflare_model', '@cf/black-forest-labs/flux-1-schnell');

            if ($accountId && $token) {
                $response = Http::withToken($token)
                    ->timeout(60)
                    ->post("https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/run/{$model}", [
                        'prompt' => $prompt,
                        'steps' => 4,
                    ]);

                $response->throw();
                $base64 = $response->json('result.image');
                if (! $base64) {
                    throw new RuntimeException('Cloudflare Workers AI returned no image payload.');
                }

                file_put_contents($outputPath, base64_decode($base64));

                return;
            }
        }

        // Dummy/local fallback: write a valid 1x1 PNG or SVG depending on extension.
        if (str_ends_with(strtolower($outputPath), '.svg')) {
            $safePrompt = htmlspecialchars(mb_strimwidth($prompt, 0, 120, '...'), ENT_QUOTES, 'UTF-8');
            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="{$height}" viewBox="0 0 {$width} {$height}">
  <rect width="100%" height="100%" fill="#0f172a"/>
  <rect x="40" y="40" width="{$this->innerWidth($width)}" height="{$this->innerHeight($height)}" rx="24" fill="#1e293b" stroke="#6366f1" stroke-width="4"/>
  <text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#f8fafc" font-family="sans-serif" font-size="28">{$safePrompt}</text>
</svg>
SVG;
            file_put_contents($outputPath, $svg);

            return;
        }

        // Minimal valid 1x1 PNG
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        file_put_contents($outputPath, $png);
    }

    private function innerWidth(int $width): int
    {
        return max(100, $width - 80);
    }

    private function innerHeight(int $height): int
    {
        return max(100, $height - 80);
    }
}
