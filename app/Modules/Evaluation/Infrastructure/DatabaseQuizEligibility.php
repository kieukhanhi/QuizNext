<?php

namespace App\Modules\Evaluation\Infrastructure;

use App\Modules\Evaluation\Contracts\QuizEligibility;
use Illuminate\Support\Facades\DB;

final class DatabaseQuizEligibility implements QuizEligibility
{
    public function forEmployee(int $employee): array
    {
        return DB::table('evaluation_participants as p')->join('evaluation_cycles as c', 'c.id', '=', 'p.cycle_id')
            ->where('p.employee_id', $employee)->where('c.state', '<>', 'draft')->orderByDesc('p.id')
            ->get(['p.id', 'p.cycle_id', 'p.group_id', 'p.eligibility_state', 'c.name as cycle_name', 'c.state as cycle_state'])
            ->map(fn ($row) => (array) $row)->all();
    }

    public function participant(int $participant): array
    {
        $row = DB::table('evaluation_participants')->where('id', $participant)->first();
        abort_if($row === null, 404);

        return (array) $row;
    }

    public function publishedCycle(int $cycle): array
    {
        $row = DB::table('evaluation_cycles')->where('id', $cycle)->first();
        abort_unless($row !== null && in_array($row->state, ['scheduled', 'active'], true) && $row->locked_at === null, 409);
        $config = DB::table('cycle_versions')->where('cycle_id', $cycle)->where('state', 'published')->value('config');
        abort_if($config === null, 409);

        return json_decode((string) $config, true, 512, JSON_THROW_ON_ERROR);
    }

    public function lockCycle(int $cycle): void
    {
        abort_unless(DB::connection()->transactionLevel() > 0, 409);
        abort_unless(DB::table('evaluation_cycles')->where('id', $cycle)->lockForUpdate()->first() !== null, 404);
    }
}
