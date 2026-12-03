<?php

namespace App\Modules\Scoring\Domain;

/** Synthetic simulator references only; never seeded or selected by default. */
final class LegacyReferences
{
    public static function all(): array
    {
        $a = ['kind' => 'staged', 'weights' => ['performance' => 7000, 'knowledge' => 3000, 'attitude' => 3000, 'work' => 7000], 'exemption' => 'block', 'retake' => 'explicit', 'attitude_basis' => 'fixed_360', 'rounding' => ['knowledge' => 0, 'work' => 0, 'final' => 0, 'mode' => 'half_up'], 'ratings' => []];
        foreach ([[null, 'NI', 'Need Improvement'], [85, 'P', 'Progressing'], [95, 'SC', 'Strong Contribution'], [100, 'DI', 'Differentiated Impact'], [110, 'GC', 'Game Changer']] as [$lower, $code, $label]) {
            $a['ratings'][] = ['code' => $code, 'label' => $label, 'lower' => $lower, 'attitude_lower' => null];
        }
        $b = ['kind' => 'matrix', 'weights' => ['performance' => 8000, 'knowledge' => 2000, 'attitude' => 0, 'work' => 0], 'exemption' => 'block', 'retake' => 'explicit', 'attitude_basis' => 'fixed_360', 'rounding' => ['knowledge' => 2, 'work' => 6, 'final' => 6, 'mode' => 'half_up'], 'ratings' => []];
        $names = ['NI' => 'Need Improvement', 'BE' => 'Becoming Effective', 'E' => 'Effective', 'DI' => 'Differentiated Impact', 'EX' => 'Exceptional'];
        foreach ([[null, ['NI', 'NI', 'NI']], [50, ['NI', 'BE', 'BE']], [85, ['BE', 'E', 'DI']], [110, ['BE', 'DI', 'EX']], [125, ['DI', 'EX', 'EX']]] as [$lower, $codes]) {
            foreach ([null, 120, 280] as $index => $attitude) {
                $code = $codes[$index];
                $b['ratings'][] = ['code' => $code, 'label' => $names[$code], 'lower' => $lower, 'attitude_lower' => $attitude];
            }
        }

        return ['legacy_list' => $a, 'legacy_detail' => $b];
    }
}
