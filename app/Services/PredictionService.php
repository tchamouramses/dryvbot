<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PredictionService
{
    private string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = config('services.prediction.url', 'http://localhost:8001');
    }

    /**
     * Get the predicted delivery time (in minutes) between two rooms.
     * Falls back to a default heuristic if the prediction service is unavailable.
     */
    public function predict(string $fromRoomId, string $toRoomId): int
    {
        try {
            $response = Http::timeout(3)->post("{$this->baseUrl}/predict", [
                'from_room_id' => $fromRoomId,
                'to_room_id' => $toRoomId,
            ]);

            if ($response->successful()) {
                return (int) $response->json('predicted_minutes', 5);
            }
        } catch (\Throwable $e) {
            Log::warning('Prediction service unavailable, using fallback', ['error' => $e->getMessage()]);
        }

        return $this->fallbackPrediction($fromRoomId, $toRoomId);
    }

    /**
     * Simple heuristic fallback: 5 minutes base + up to 10 minutes based on room IDs.
     */
    private function fallbackPrediction(string $fromRoomId, string $toRoomId): int
    {
        $diff = abs((int) $fromRoomId - (int) $toRoomId);
        return max(2, min(30, 5 + $diff));
    }
}
