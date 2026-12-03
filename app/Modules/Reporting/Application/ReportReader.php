<?php

namespace App\Modules\Reporting\Application;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReportReader
{
    public const LIMIT = 5000;

    public function __construct(private ReportScope $scope) {}

    public function cycles(int $actor, string $type): array
    {
        $ids = $this->scope->ids($actor, $type);
        abort_if($ids === [], 403);
        if ($type === 'passport') {
            return DB::table('passport_periods')->whereIn('state', ['active', 'closed', 'archived'])->orderByDesc('id')->limit(100)->get(['id', 'name', 'completion_policy'])->filter(function ($row) use ($ids): bool {
                $policy = json_decode((string) $row->completion_policy, true, 512, JSON_THROW_ON_ERROR);
                foreach ($policy['roster'] ?? [] as $people) {
                    if ($people !== [] && ($ids === null || array_intersect($ids, $people) !== [])) {
                        return true;
                    }
                }

                return false;
            })->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name])->values()->all();
        }
        $q = DB::table('evaluation_cycles as c')->whereIn('c.state', ['scheduled', 'active', 'reviewing', 'completed', 'archived'])->whereExists(function ($q) use ($ids): void {
            $q->selectRaw('1')->from('evaluation_participants as p')->whereColumn('p.cycle_id', 'c.id');
            if ($ids !== null) {
                $q->whereIn('p.employee_id', $ids);
            }
        });

        return $q->orderByDesc('c.id')->limit(100)->get(['c.id', 'c.name'])->map(fn ($r) => (array) $r)->all();
    }

    private function base(int $cycle, ?array $ids): Builder
    {
        $q = DB::table('evaluation_participants as p')->join('evaluation_cycles as c', 'c.id', '=', 'p.cycle_id')->join('cycle_versions as v', fn ($j) => $j->on('v.id', '=', 'p.cycle_version_id')->on('v.cycle_id', '=', 'p.cycle_id'))->where('p.cycle_id', $cycle)->whereIn('c.state', ['scheduled', 'active', 'reviewing', 'completed', 'archived'])->where('v.state', 'published');
        if ($ids !== null) {
            $q->whereIn('p.employee_id', $ids);
        }

        return $q;
    }

    private function limit(Builder $query): array
    {
        $rows = $query->limit(self::LIMIT + 1)->get()->all();
        if (count($rows) > self::LIMIT) {
            throw ValidationException::withMessages(['cycle_id' => 'Phạm vi vượt 5.000 dòng. Thu hẹp theo nhân viên hoặc nhóm.']);
        }

        return $rows;
    }

    private function score(mixed $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 6, '.', '');
    }

    private function cycleRows(int $cycle, ?array $ids, string $type, array $filters): array
    {
        $q = $this->base($cycle, $ids)->select('p.id as participant_id', 'p.employee_id', 'p.group_id', 'p.eligibility_state', 'p.scope_snapshot', 'v.config')->orderBy('p.employee_id');
        if (! empty($filters['employee_id'])) {
            $q->where('p.employee_id', $filters['employee_id']);
        }
        if (! empty($filters['group_id'])) {
            $q->where('p.group_id', $filters['group_id']);
        }
        if ($type === 'knowledge') {
            $q->leftJoin('exam_attempts as a', fn ($j) => $j->on('a.participant_id', '=', 'p.id')->on('a.cycle_id', '=', 'p.cycle_id')->where('a.origin', 'native'))->leftJoin('knowledge_results as k', fn ($j) => $j->on('k.attempt_id', '=', 'a.id')->where('k.origin', 'native')->where('k.quality', 'complete'))->addSelect('k.id as source_id', 'a.id as attempt_id', 'a.attempt_no as revision', 'a.state as source_state', 'k.percentage as score', 'k.question_count', 'k.correct_count')->orderBy('a.attempt_no');
        } elseif ($type === 'attitude') {
            $q->leftJoin('assessments as a', function ($j): void {
                $j->on('a.participant_id', '=', 'p.id')->where('a.state', 'approved')->where('a.origin', 'native')->whereRaw("a.revision = (select max(a2.revision) from assessments a2 where a2.participant_id = p.id and a2.state = 'approved' and a2.origin = 'native')");
            })->addSelect('a.id as source_id', 'a.revision', 'a.score', 'a.template_version_id')->selectSub(fn ($s) => $s->from('assessment_criteria')->selectRaw('sum(max_points)')->whereColumn('template_version_id', 'a.template_version_id'), 'maximum');
        } elseif ($type === 'performance') {
            $q->leftJoin('performance_results as a', function ($j): void {
                $j->on('a.participant_id', '=', 'p.id')->where('a.state', 'approved')->whereRaw("a.revision = (select max(a2.revision) from performance_results a2 where a2.participant_id = p.id and a2.state = 'approved')");
            })->addSelect('a.id as source_id', 'a.revision', 'a.score');
        } else {
            $q->leftJoin('published_result_pointers as x', 'x.participant_id', '=', 'p.id')->leftJoin('evaluation_results as a', fn ($j) => $j->on('a.id', '=', 'x.result_id')->on('a.participant_id', '=', 'p.id')->where('a.state', 'published')->where('a.origin', 'native'))->addSelect('a.id as source_id', 'a.revision', 'a.final_score as score', 'a.rule_version_id', 'a.rating_code', 'a.intermediate_values');
        }
        $rows = [];
        foreach ($this->limit($q) as $row) {
            $snapshot = json_decode((string) $row->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $config = json_decode((string) $row->config, true, 512, JSON_THROW_ON_ERROR);
            $state = $row->eligibility_state !== 'eligible' ? $row->eligibility_state : ($type !== 'combined' && ! isset($config['components'][$type]) ? 'disabled' : ($type !== 'combined' && isset($snapshot['component_exemptions'][$type]) ? 'exempt' : 'missing'));
            $ready = $row->source_id !== null && ($type !== 'knowledge' || ($row->source_state === 'published' && $row->score !== null));
            if ($ready) {
                $state = $type === 'knowledge' || $type === 'combined' ? 'published' : 'approved';
            } elseif ($type === 'knowledge' && $row->attempt_id !== null && $state === 'missing') {
                $state = 'unreleased';
            }
            $item = ['employee_id' => (int) $row->employee_id, 'code' => (string) ($snapshot['code'] ?? ''), 'name' => (string) ($snapshot['full_name'] ?? ''), 'group_id' => $row->group_id === null ? null : (int) $row->group_id, 'state' => $state, 'source_id' => $ready ? (int) $row->source_id : null, 'revision' => $type === 'knowledge' && $row->revision !== null ? (int) $row->revision : ($ready ? (int) $row->revision : null), 'score' => $ready ? $this->score($row->score) : null];
            if ($type === 'knowledge') {
                $item['question_count'] = $ready ? (int) $row->question_count : null;
                $item['correct_count'] = $ready ? (int) $row->correct_count : null;
            } elseif ($type === 'attitude') {
                $item['maximum'] = $ready ? (int) $row->maximum : null;
                $item['template_version_id'] = $ready ? (int) $row->template_version_id : null;
            } elseif ($type === 'combined') {
                $values = $ready ? json_decode((string) $row->intermediate_values, true, 512, JSON_THROW_ON_ERROR) : [];
                $item['rule_version_id'] = $ready ? (int) $row->rule_version_id : null;
                $item['rating_code'] = $ready ? $row->rating_code : null;
                $item['rating_label'] = $values['rating_label'] ?? null;
                $item['work_score'] = $values['work_score'] ?? null;
            }
            $rows[] = $item;
        }

        return $rows;
    }

    private function passportRows(int $period, ?array $ids, array $filters): array
    {
        $row = DB::table('passport_periods')->where('id', $period)->whereIn('state', ['active', 'closed', 'archived'])->first();
        abort_if($row === null, 404);
        $policy = json_decode((string) $row->completion_policy, true, 512, JSON_THROW_ON_ERROR);
        $roster = [];
        foreach ($policy['roster'] ?? [] as $task => $people) {
            foreach ($people as $person) {
                if ($ids === null || in_array($person, $ids, true)) {
                    $roster[$person][] = (int) $task;
                }
            }
        }
        $q = DB::table('employees')->whereIn('id', array_keys($roster))->orderBy('id')->select('id', 'code', 'full_name', 'group_id');
        if (! empty($filters['employee_id'])) {
            $q->where('id', $filters['employee_id']);
        }
        if (! empty($filters['group_id'])) {
            $q->where('group_id', $filters['group_id']);
        }
        $people = $this->limit($q);
        $counts = DB::table('passport_submissions as s')->join('passport_period_tasks as t', 't.id', '=', 's.period_task_id')->where('t.period_id', $period)->whereIn('s.employee_id', array_map(fn ($p) => $p->id, $people))->where('s.origin', 'native')->where('s.state', 'confirmed')->distinct()->get(['s.employee_id', 's.period_task_id'])->groupBy('employee_id');
        $rows = [];
        foreach ($people as $person) {
            $confirmed = $counts->get($person->id, collect())->filter(fn ($s) => in_array((int) $s->period_task_id, $roster[$person->id], true))->count();
            $minimum = (int) $policy['minimum_confirmed'];
            $rows[] = ['employee_id' => (int) $person->id, 'code' => $person->code, 'name' => $person->full_name, 'group_id' => $person->group_id, 'state' => $confirmed >= $minimum ? 'complete' : 'incomplete', 'assigned' => count($roster[$person->id]), 'confirmed' => $confirmed, 'minimum' => $minimum];
        }

        return $rows;
    }

    private function compare(int $cycle, int $other, ?array $ids, array $filters): array
    {
        $a = $this->cycleRows($cycle, $ids, 'combined', $filters);
        $b = $this->cycleRows($other, $ids, 'combined', $filters);
        $left = array_column($a, null, 'employee_id');
        $right = array_column($b, null, 'employee_id');
        $keys = array_unique([...array_keys($left), ...array_keys($right)]);
        sort($keys);
        abort_if(count($keys) > self::LIMIT, 422);
        $rows = [];
        foreach ($keys as $id) {
            $x = $left[$id] ?? null;
            $y = $right[$id] ?? null;
            $person = $x ?? $y;
            $same = $x !== null && $y !== null && $x['rule_version_id'] !== null && $x['rule_version_id'] === $y['rule_version_id'];
            $comparable = $same && $x['score'] !== null && $y['score'] !== null;
            $rows[] = ['employee_id' => (int) $id, 'code' => $person['code'], 'name' => $person['name'], 'group_id' => $person['group_id'], 'state' => $comparable ? 'comparable' : 'not_comparable', 'score_a' => $x['score'] ?? null, 'score_b' => $y['score'] ?? null, 'rating_a' => $x['rating_label'] ?? null, 'rating_b' => $y['rating_label'] ?? null, 'rule_a' => $x['rule_version_id'] ?? null, 'rule_b' => $y['rule_version_id'] ?? null, 'source_a' => $x['source_id'] ?? null, 'source_b' => $y['source_id'] ?? null, 'delta' => $comparable ? $this->score((float) $y['score'] - (float) $x['score']) : null];
        }

        return $rows;
    }

    public function read(int $actor, string $type, array $filters, bool $export = false): array
    {
        $ids = $this->scope->ids($actor, $type, $export);
        abort_if($ids === [], 403);
        $cycle = (int) ($filters['cycle_id'] ?? 0);
        $other = (int) ($filters['other_cycle_id'] ?? 0);
        $allowed = array_map(fn ($c) => (int) $c['id'], $this->cycles($actor, $type));
        if ($cycle === 0) {
            return [];
        }
        abort_unless(in_array($cycle, $allowed, true), 404);
        if ($type === 'comparison') {
            if ($other === 0) {
                return [];
            }
            abort_unless($other !== $cycle && in_array($other, $allowed, true), 404);
        }
        $rows = match ($type) {
            'passport' => $this->passportRows($cycle, $ids, $filters),
            'comparison' => $this->compare($cycle, $other, $ids, $filters),
            default => $this->cycleRows($cycle, $ids, $type, $filters),
        };
        $search = mb_strtolower((string) ($filters['search'] ?? ''));
        $status = $filters['state'] ?? null;

        return array_values(array_filter($rows, fn ($row) => ($status === null || $status === '' || $row['state'] === $status) && ($search === '' || str_contains(mb_strtolower($row['code'].' '.$row['name']), $search))));
    }

    public function summary(array $rows): array
    {
        $states = [];
        $people = [];
        $ratings = [];
        foreach ($rows as $row) {
            $states[$row['state']] = ($states[$row['state']] ?? 0) + 1;
            $people[$row['employee_id']] = true;
            if (isset($row['rule_version_id'], $row['rating_code'], $row['rating_label'])) {
                $key = $row['rule_version_id'].':'.$row['rating_code'];
                $ratings[$key] ??= ['rule' => $row['rule_version_id'], 'code' => $row['rating_code'], 'label' => $row['rating_label'], 'count' => 0];
                $ratings[$key]['count']++;
            }
        }
        ksort($states);

        return ['rows' => count($rows), 'people' => count($people), 'states' => $states, 'ratings' => array_values($ratings)];
    }
}
