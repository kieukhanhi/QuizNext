<?php

namespace App\Modules\Scoring\Domain;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RuleDefinition
{
    /** Validate a deliberately closed configuration language. No executable formulas. */
    public function validate(array $input): array
    {
        $v = Validator::make($input, [
            'kind' => ['required', 'in:weighted,staged,matrix'],
            'weights' => ['required', 'array:performance,knowledge,attitude,work'],
            'weights.performance' => ['required', 'integer', 'between:0,10000'],
            'weights.knowledge' => ['required', 'integer', 'between:0,10000'],
            'weights.attitude' => ['required', 'integer', 'between:0,10000'],
            'weights.work' => ['required', 'integer', 'between:0,10000'],
            'exemption' => ['required', 'in:block,redistribute'],
            'retake' => ['required', 'in:latest,best,explicit'],
            'attitude_basis' => ['required', 'in:actual,fixed_360'],
            'rounding' => ['required', 'array:knowledge,work,final,mode'],
            'rounding.knowledge' => ['required', 'integer', 'between:0,6'],
            'rounding.work' => ['required', 'integer', 'between:0,6'],
            'rounding.final' => ['required', 'integer', 'between:0,6'],
            'rounding.mode' => ['required', 'in:half_up,down'],
            'ratings' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'ratings.*' => ['required', 'array:code,label,lower,attitude_lower'],
            'ratings.*.code' => ['required', 'regex:/^[A-Z0-9_-]{1,64}$/D'],
            'ratings.*.label' => ['required', 'string', 'max:160'],
            'ratings.*.lower' => ['nullable', 'integer', 'between:0,999999'],
            'ratings.*.attitude_lower' => ['nullable', 'integer', 'between:0,5000000'],
        ])->validate();
        $w = array_map('intval', $v['weights']);
        $kind = $v['kind'];
        $ok = match ($kind) {
            'weighted' => $w['performance'] + $w['knowledge'] + $w['attitude'] === 10000 && $w['work'] === 0,
            'staged' => $w['performance'] + $w['knowledge'] === 10000 && $w['work'] + $w['attitude'] === 10000,
            'matrix' => $w['performance'] + $w['knowledge'] === 10000 && $w['work'] === 0 && $w['attitude'] === 0 && $v['exemption'] === 'block',
            default => false,
        };
        if (! $ok) {
            throw ValidationException::withMessages(['weights' => 'Tổng trọng số mỗi tầng phải bằng 10000 (100%). Ma trận không tái phân bổ miễn đánh giá.']);
        }
        $ratings = [];
        $labels = [];
        $keys = [];
        foreach ($v['ratings'] as $row) {
            $lower = isset($row['lower']) ? (int) $row['lower'] : null;
            $attitude = isset($row['attitude_lower']) ? (int) $row['attitude_lower'] : null;
            $key = ($lower ?? 'min').':'.($attitude ?? 'min');
            if (isset($keys[$key]) || ($kind !== 'matrix' && $attitude !== null) || (isset($labels[$row['code']]) && $labels[$row['code']] !== $row['label'])) {
                throw ValidationException::withMessages(['ratings' => 'Ngưỡng bị trùng hoặc mã xếp loại có tên không nhất quán.']);
            }
            $keys[$key] = true;
            $labels[$row['code']] = $row['label'];
            $ratings[] = ['code' => $row['code'], 'label' => $row['label'], 'lower' => $lower, 'attitude_lower' => $attitude];
        }
        if (! isset($keys['min:min'])) {
            throw ValidationException::withMessages(['ratings' => 'Phải có mức nền (lower=null, attitude_lower=null).']);
        }
        if ($kind === 'matrix') {
            $xs = array_unique(array_map(fn ($r) => $r['lower'] === null ? 'min' : (string) $r['lower'], $ratings));
            $ys = array_unique(array_map(fn ($r) => $r['attitude_lower'] === null ? 'min' : (string) $r['attitude_lower'], $ratings));
            foreach ($xs as $x) {
                foreach ($ys as $y) {
                    if (! isset($keys[$x.':'.$y])) {
                        throw ValidationException::withMessages(['ratings' => 'Ma trận phải có đủ mọi ô của các ngưỡng W và thái độ.']);
                    }
                }
            }
        }
        $v['weights'] = $w;
        $v['rounding']['knowledge'] = (int) $v['rounding']['knowledge'];
        $v['rounding']['work'] = (int) $v['rounding']['work'];
        $v['rounding']['final'] = (int) $v['rounding']['final'];
        $v['ratings'] = $ratings;

        return $v;
    }
}
