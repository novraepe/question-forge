<?php

namespace App\Actions\Ai;

class AiGenerationMarks
{
    public const int Total = 100;

    public const array DefaultWeights = [
        'easy' => ['C1' => 1, 'C2' => 2, 'C3' => 3, 'C4' => 4, 'C5' => 5, 'C6' => 6],
        'medium' => ['C1' => 2, 'C2' => 3, 'C3' => 4, 'C4' => 5, 'C5' => 6, 'C6' => 7],
        'hard' => ['C1' => 3, 'C2' => 4, 'C3' => 5, 'C4' => 6, 'C5' => 7, 'C6' => 8],
    ];

    private const int UnitsPerPoint = 100_000;

    /**
     * @param  array<int, array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>}>  $candidates
     * @param  array<string, array<string, string>>  $rules
     * @return array<int, array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>}>
     */
    public static function distribute(array $candidates, int $total, array $rules): array
    {
        ksort($candidates, SORT_NUMERIC);
        $weights = [];
        foreach ($candidates as $index => $candidate) {
            $difficulty = $candidate['draft']['difficulty'] ?? null;
            $bloom = $candidate['draft']['bloom_level'] ?? null;
            $default = self::DefaultWeights[$difficulty ?? 'medium'][$bloom ?? 'C3'];
            $weight = $rules[$difficulty ?? ''][$bloom ?? ''] ?? $default;
            $weights[$index] = (int) round((float) $weight * self::UnitsPerPoint);
        }

        $units = $total * self::UnitsPerPoint;
        $totalWeight = array_sum($weights);
        $marks = $remainders = [];
        foreach ($weights as $index => $weight) {
            $quota = $units * $weight;
            $marks[$index] = intdiv($quota, $totalWeight);
            $remainders[$index] = $quota % $totalWeight;
        }

        // Award spare units by largest remainder, with ties following question order.
        arsort($remainders, SORT_NUMERIC);
        foreach (array_slice(array_keys($remainders), 0, $units - array_sum($marks)) as $index) {
            $marks[$index]++;
        }

        // Keep every mark positive, even for very small custom weights.
        if ($marks !== []) {
            $largest = array_search(max($marks), $marks, true);
            $zeroMarks = array_keys($marks, 0, true);
            $marks[$largest] -= count($zeroMarks);
            foreach ($zeroMarks as $index) {
                $marks[$index] = 1;
            }
        }

        foreach ($candidates as $index => $candidate) {
            $candidate['draft']['default_mark'] = rtrim(rtrim(number_format($marks[$index] / self::UnitsPerPoint, 5, '.', ''), '0'), '.');
            $candidates[$index] = $candidate;
        }

        return $candidates;
    }
}
