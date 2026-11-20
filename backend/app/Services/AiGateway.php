<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class AiGateway
{
    public static function stream(array $payload, callable $chunk): array
    {
        try {
            $response = Http::withHeaders(['X-AI-Secret' => config('services.ai.secret')])
                ->accept('text/event-stream')->connectTimeout(10)->timeout(180)
                ->withOptions(['stream' => true])->post(rtrim(config('services.ai.url'), '/').'/chat/stream', $payload);
            if (! $response->successful()) {
                return ['ok' => false, 'status' => $response->status()];
            }
            $body = $response->toPsrResponse()->getBody();
            while (! $body->eof()) {
                $bytes = $body->read(1024);
                if ($bytes !== '') {
                    $chunk($bytes);
                }
            }

            return ['ok' => true, 'status' => $response->status()];
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'status' => 503];
        }
    }
}
