<?php

namespace App\Modules\Reporting\Application;

final class ReportColumns
{
    public static function for(string $type): array
    {
        $base = ['code' => 'Mã nhân viên', 'name' => 'Họ tên', 'group_id' => 'Nhóm ID', 'state' => 'Trạng thái'];
        $source = ['source_id' => 'ID nguồn', 'revision' => 'Phiên bản / lượt', 'score' => 'Điểm'];

        return $base + match ($type) {
            'knowledge' => $source + ['question_count' => 'Số câu', 'correct_count' => 'Số đúng'],
            'attitude' => $source + ['maximum' => 'Tối đa', 'template_version_id' => 'Phiên bản tiêu chí'],
            'performance' => $source,
            'combined' => $source + ['rule_version_id' => 'Phiên bản quy tắc', 'work_score' => 'Điểm công việc', 'rating_code' => 'Mã xếp loại', 'rating_label' => 'Xếp loại'],
            'passport' => ['assigned' => 'Được giao', 'confirmed' => 'Đã xác nhận', 'minimum' => 'Tối thiểu'],
            'comparison' => ['score_a' => 'Điểm kỳ A', 'score_b' => 'Điểm kỳ B', 'delta' => 'Chênh lệch B - A', 'rating_a' => 'Xếp loại A', 'rating_b' => 'Xếp loại B', 'rule_a' => 'Quy tắc A', 'rule_b' => 'Quy tắc B', 'source_a' => 'ID nguồn A', 'source_b' => 'ID nguồn B'],
            default => [],
        };
    }

    public static function hash(array $rows): string
    {
        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }
}
