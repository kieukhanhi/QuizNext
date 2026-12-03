<?php

namespace App\Modules\Scoring\Domain;

use Illuminate\Validation\ValidationException;

final class ScoreCalculator
{
    private const UNIT = 1000000;

    private function units(string $value): int
    {
        if (! preg_match('/^(?:0|[1-9][0-9]{0,5})(?:\.[0-9]{1,6})?$/D', $value)) {
            throw ValidationException::withMessages(['score' => 'Điểm không hợp lệ (0 đến 999999.999999, tối đa 6 số lẻ).']);
        }
        $parts = explode('.', $value, 2);

        return (int) $parts[0] * self::UNIT + (int) str_pad($parts[1] ?? '', 6, '0');
    }

    private function decimal(int $value): string
    {
        return intdiv($value, self::UNIT).'.'.str_pad((string) ($value % self::UNIT), 6, '0', STR_PAD_LEFT);
    }

    private function divide(int $numerator, int $denominator, int $precision, string $mode): int
    {
        $quantum = 10 ** (6 - $precision);
        $divisor = $denominator * $quantum;
        $whole = intdiv($numerator, $divisor);
        if ($mode === 'half_up' && $numerator % $divisor >= intdiv($divisor + 1, 2)) {
            $whole++;
        }

        return $whole * $quantum;
    }

    private function weighted(array $values, array $weights, int $precision, string $mode): ?int
    {
        $total = 0;
        $denominator = 0;
        foreach ($weights as $key => $weight) {
            if ($weight > 0 && $values[$key] !== null) {
                $total += $values[$key] * $weight;
                $denominator += $weight;
            }
        }

        return $denominator === 0 ? null : $this->divide($total, $denominator, $precision, $mode);
    }

    /** Inputs are explicit approved values or explicit exemptions; never substitute missing data with zero. */
    public function calculate(array $rule, array $input): array
    {
        $w = $rule['weights'];
        $r = $rule['rounding'];
        $kind = $rule['kind'];
        $values = ['performance' => null, 'knowledge' => null, 'attitude' => null];
        $rawAttitude = null;
        $missing = [];
        foreach ($values as $key => $_) {
            $needed = $kind === 'matrix' ? ($key === 'attitude' || $w[$key] > 0) : ($w[$key] > 0 && ($kind !== 'staged' || $key === 'attitude' || $w['work'] > 0));
            if (! $needed) {
                continue;
            }
            $row = $input[$key] ?? ['state' => 'missing'];
            if (in_array($row['state'], ['exempt', 'disabled'], true) && $rule['exemption'] === 'redistribute') {
                continue;
            }
            if ($row['state'] !== 'ready') {
                $missing[] = $key;

                continue;
            }
            if ($key === 'attitude') {
                $raw = (int) $row['score'];
                $maximum = (int) ($row['maximum'] ?? 0);
                if ($raw < 0 || $maximum < 1 || $maximum > 5000000 || $raw > $maximum || (float) $row['score'] !== (float) $raw || ($rule['attitude_basis'] === 'fixed_360' && $maximum !== 360)) {
                    throw ValidationException::withMessages(['attitude' => 'Thang điểm thái độ không tương thích với quy tắc.']);
                }
                $rawAttitude = $raw;
                $values[$key] = $this->divide($raw * 100 * self::UNIT, $maximum, 6, $r['mode']);
            } else {
                $values[$key] = $this->units((string) $row['score']);
                if ($key === 'knowledge') {
                    if ($values[$key] > 100 * self::UNIT) {
                        throw ValidationException::withMessages(['knowledge' => 'Điểm kiến thức vượt 100%.']);
                    }
                    $values[$key] = $this->divide($values[$key], 1, $r['knowledge'], $r['mode']);
                }
            }
        }
        if ($missing !== []) {
            return ['state' => 'incomplete', 'missing' => $missing, 'final_score' => null, 'rating_code' => null, 'rating_label' => null, 'work_score' => null];
        }
        $work = $kind === 'weighted' ? null : $this->weighted($values, ['performance' => $w['performance'], 'knowledge' => $w['knowledge']], $r['work'], $r['mode']);
        $final = match ($kind) {
            'weighted' => $this->weighted($values, ['performance' => $w['performance'], 'knowledge' => $w['knowledge'], 'attitude' => $w['attitude']], $r['final'], $r['mode']),
            'staged' => $this->weighted(['work' => $work, 'attitude' => $values['attitude']], ['work' => $w['work'], 'attitude' => $w['attitude']], $r['final'], $r['mode']),
            'matrix' => null,
            default => throw ValidationException::withMessages(['kind' => 'Loại công thức không hợp lệ.']),
        };
        $basis = $kind === 'matrix' ? $work : $final;
        if ($basis === null) {
            return ['state' => 'incomplete', 'missing' => ['no_weighted_input'], 'final_score' => null, 'rating_code' => null, 'rating_label' => null, 'work_score' => null];
        }
        $best = null;
        $rank = [-1, -1];
        foreach ($rule['ratings'] as $rating) {
            $lower = $rating['lower'];
            $attitude = $rating['attitude_lower'];
            // Matrix matches the legacy strict W boundary; numeric bands are inclusive.
            if ($lower !== null && ($kind === 'matrix' ? $basis <= $lower * self::UNIT : $basis < $lower * self::UNIT)) {
                continue;
            }
            if ($attitude !== null && ($rawAttitude === null || $rawAttitude < $attitude)) {
                continue;
            }
            $candidate = [$lower ?? -1, $attitude ?? -1];
            if ($best === null || $candidate > $rank) {
                $best = $rating;
                $rank = $candidate;
            }
        }
        abort_if($best === null, 409, 'Rating coverage is incomplete.');

        return ['state' => 'draft', 'missing' => [], 'final_score' => $final === null ? null : $this->decimal($final), 'rating_code' => $best['code'], 'rating_label' => $best['label'], 'work_score' => $work === null ? null : $this->decimal($work)];
    }
}
