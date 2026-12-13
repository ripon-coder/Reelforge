<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class ImageController extends Controller
{
    public function ImageGenerator()
    {

        $accountId = env('CLOUDFLARE_ACCOUNT_ID');
        $token = env('CLOUDFLARE_API_TOKEN');
        $prompt = "a cyberpunk lizard";

        $response = Http::withToken($token)
            ->timeout(60)
            ->post("https://api.cloudflare.com/client/v4/accounts/{$accountId}/ai/run/@cf/black-forest-labs/flux-1-schnell", [
                'prompt' => $prompt,
                'steps'  => 4,
            ]);
        $response->throw();
        $base64 = $response->json('result.image');
        abort_if(! $base64, 500, 'No image returned');
        $path = 'ai/' . uniqid() . '.jpg';
        Storage::disk('public')->put($path, base64_decode($base64));
        return $path;
    }
}