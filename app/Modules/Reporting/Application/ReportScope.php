<?php

namespace App\Modules\Reporting\Application;

use App\Modules\Identity\Contracts\AccessControl;

final class ReportScope
{
    public const TYPES = [
        'knowledge' => 'knowledge.read',
        'attitude' => 'assessment.read',
        'performance' => 'performance.read',
        'combined' => 'scoring.read',
        'passport' => 'passport.read',
        'comparison' => 'scoring.read',
    ];

    public function __construct(private AccessControl $access) {}

    /** Null is global; empty is denied. Intersect every applicable grant. */
    public function ids(int $actor, string $type, bool $export = false): ?array
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $permissions = ['reporting.read', self::TYPES[$type]];
        if ($type !== 'passport') {
            $permissions[] = 'evaluation.read';
        }
        if ($export) {
            $permissions[] = 'reporting.export';
        }
        $scope = null;
        foreach ($permissions as $permission) {
            $ids = $this->access->employeeIds($actor, $permission);
            if ($ids !== null) {
                $scope = $scope === null ? $ids : array_values(array_intersect($scope, $ids));
            }
        }

        return $scope;
    }

    public function types(int $actor): array
    {
        return array_values(array_filter(array_keys(self::TYPES), fn ($type) => $this->ids($actor, $type) !== []));
    }
}
