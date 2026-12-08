<?php

namespace App\Modules\Matchmaking;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class PoruthamRanking
{
    public function rerank(array $matches): ?array
    {
        $model = config('matrimony.porutham_ollama_model');
        if (! is_string($model) || ! preg_match('/\A[a-z0-9][a-z0-9_.:-]{0,79}\z/i', $model)
            || str_contains(strtolower($model), 'cloud') || count($matches) < 2) {
            return null;
        }

        $shortlist = array_slice($matches, 0, 3);
        $features = [];
        foreach ($shortlist as $index => $entry) {
            $features[] = [
                'candidate' => $index + 1,
                'preference_fit' => $entry['match']['score'],
                'coverage' => $entry['match']['coverage'],
                'mutual_preferences' => $entry['match']['mutual'],
                'traditional_checks_matched' => $entry['porutham']['matched'],
                'traditional_checks_partial' => $entry['porutham']['partial'],
            ];
        }

        $input = json_encode($features, JSON_THROW_ON_ERROR);
        $key = 'porutham-order:'.hash('sha256', $model.'|'.$input);
        $order = Cache::get($key);
        if ($order === null) {
            try {
                $result = Http::connectTimeout(1)->timeout(5)->withoutRedirecting()->withOptions(['proxy' => ''])
                    ->post('http://127.0.0.1:11434/api/generate', [
                        'model' => $model, 'stream' => false, 'format' => 'json', 'options' => ['temperature' => 0, 'num_predict' => 48],
                        'system' => 'Order the shortlisted candidates using only the given numbers. Prioritize mutual preferences, preference fit and evidence coverage. Treat traditional checks as a user preference. Return only JSON with an order array containing each candidate number exactly once.',
                        'prompt' => $input,
                    ]);
                $generated = $result->successful() ? $result->json('response') : null;
                $order = is_string($generated) ? (json_decode($generated, true)['order'] ?? null) : null;
            } catch (Throwable) {
                return null;
            }
        }

        if (! is_array($order) || ! array_is_list($order)) {
            return null;
        }
        $sorted = $order;
        sort($sorted);
        if ($sorted !== range(1, count($shortlist))) {
            return null;
        }
        Cache::put($key, $order, now()->addMinutes(30));

        return [...array_map(fn (int $number) => $shortlist[$number - 1], $order), ...array_slice($matches, count($shortlist))];
    }
}
