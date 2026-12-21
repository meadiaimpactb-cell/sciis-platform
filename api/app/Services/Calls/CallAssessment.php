<?php

declare(strict_types=1);

namespace App\Services\Calls;

/** CALL — what the recorded answers amount to under the current guide: three axes, what is missing, what blocks. */
final class CallAssessment
{
    public function __construct(private readonly CallGuideService $guide) {}

    /**
     * @param  array<string, mixed>  $answers
     * @return array{started: bool, axes: array<string, int>, score: int, missing: list<string>, blockers: list<string>, verdict: string}
     */
    public function of(array $answers): array
    {
        $got = $of = array_fill_keys(CallGuideService::AXES, 0.0);
        $missing = $blockers = [];
        $started = false;
        foreach ($this->guide->questions() as $q) {
            if (! CallGuideService::visible($q, $answers)) {
                continue;
            }
            $value = $answers[$q['id']] ?? null;
            $given = $value !== null && $value !== '' && $value !== [];
            $started = $started || $given;
            if ($q['required'] && ! $given) {
                $missing[] = $q['text'];
            }
            $picks = CallGuideService::picks($value);
            $picked = array_values(array_filter($q['options'], fn (array $o): bool => in_array($o['id'], $picks, true)));
            foreach ($picked as $option) {
                if ($option['stop']) {
                    $blockers[] = $q['text'].' '.$option['label'];
                }
            }
            if ($q['scoring'] === null) {
                continue;
            }
            $of[$q['axis']] += CallGuideService::FULL;
            $points = array_map(fn (array $o): int => (int) $o['points'], $picked);
            $got[$q['axis']] += match ($q['scoring']) {
                'answered' => $given ? CallGuideService::FULL : 0,
                'required' => CallGuideService::FULL * count(array_filter($picked, fn (array $o): bool => $o['required'])) / max(1, count(array_filter($q['options'], fn (array $o): bool => $o['required']))),
                'best' => $points === [] ? 0 : max($points),
                default => $points === [] ? 0 : min($points),
            };
        }

        $guide = $this->guide->current();
        $axes = [];
        $score = 0;
        foreach (CallGuideService::AXES as $axis) {
            $axes[$axis] = $of[$axis] > 0 ? (int) round(100 * $got[$axis] / $of[$axis]) : 0;
            $score += $axes[$axis] * $guide['weights'][$axis];
        }

        return [
            'started' => $started, 'axes' => $axes, 'score' => (int) round($score / 100), 'missing' => $missing, 'blockers' => $blockers,
            'verdict' => match (true) {
                ! $started => 'idle',
                $blockers !== [] => 'blocked',
                $missing !== [] => 'missing',
                min($axes) >= $guide['ready_at'] => 'ready',
                default => 'weak',
            },
        ];
    }
}
