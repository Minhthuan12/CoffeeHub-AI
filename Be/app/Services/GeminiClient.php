<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GeminiClient
{
    /**
     * Gửi prompt tới Google Gemini API qua header x-goog-api-key.
     *
     * @param  string $prompt
     * @param  array  $options ['timeout' => int, 'temperature' => float, 'max_output_tokens' => int]
     * @return array ['ok' => bool, 'text' => ?string, 'status' => ?int, 'reason' => ?string, 'model' => string]
     */
    public function generateText(string $prompt, array $options = []): array
    {
        $apiKey = (string) config('services.gemini.key', '');
        $model  = (string) config('services.gemini.model', 'gemini-1.5-flash');

        if ($apiKey === '') {
            return [
                'ok'     => false,
                'text'   => null,
                'status' => null,
                'reason' => 'missing_key',
                'model'  => $model,
            ];
        }

        $timeout         = (int) ($options['timeout'] ?? 6);
        $temperature     = (float) ($options['temperature'] ?? 0.7);
        $maxOutputTokens = (int) ($options['max_output_tokens'] ?? 800);
        $url             = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        try {
            $pending = Http::timeout($timeout)->withHeaders([
                'x-goog-api-key' => $apiKey,
            ]);

            $caBundle = (string) config('services.gemini.ca_bundle', '');
            if ($caBundle !== '' && is_file($caBundle)) {
                $pending = $pending->withOptions(['verify' => $caBundle]);
            }

            $response = $pending->post($url, [
                'contents' => [
                    [
                        'role'  => 'user',
                        'parts' => [
                            ['text' => $prompt],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature'     => $temperature,
                    'maxOutputTokens' => $maxOutputTokens,
                ],
            ]);
        } catch (ConnectionException $e) {
            return [
                'ok'     => false,
                'text'   => null,
                'status' => null,
                'reason' => 'timeout: ' . $e->getMessage(),
                'model'  => $model,
            ];
        } catch (\Throwable $e) {
            return [
                'ok'     => false,
                'text'   => null,
                'status' => null,
                'reason' => 'exception: ' . $e->getMessage(),
                'model'  => $model,
            ];
        }

        if (!$response->successful()) {
            $status = $response->status();
            $group  = $status >= 500 ? '5xx' : ($status >= 400 ? '4xx' : 'http_error');
            return [
                'ok'     => false,
                'text'   => null,
                'status' => $status,
                'reason' => "{$group}_{$status}",
                'model'  => $model,
            ];
        }

        $data    = $response->json();
        $rawText = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if (!$rawText) {
            return [
                'ok'     => false,
                'text'   => null,
                'status' => $response->status(),
                'reason' => 'empty_response',
                'model'  => $model,
            ];
        }

        return [
            'ok'     => true,
            'text'   => trim((string) $rawText),
            'status' => $response->status(),
            'reason' => null,
            'model'  => $model,
        ];
    }
}
