<?php

namespace App\Modules\QuestionBank\Infrastructure;

use App\Modules\QuestionBank\Contracts\QuestionPool;
use Illuminate\Support\Facades\DB;

final class DatabaseQuestionPool implements QuestionPool
{
    public function eligibleVersions(int $category, string $difficulty, ?int $group): array
    {
        return DB::table('question_versions as v')->join('questions as q', 'q.id', '=', 'v.question_id')
            ->join('question_categories as c', 'c.id', '=', 'v.category_id')
            ->where('q.state', 'active')->where('c.state', 'active')->where('v.state', 'published')
            ->where('v.category_id', $category)->where('v.difficulty', $difficulty)
            ->where(fn ($query) => $query->whereNull('v.group_id')->orWhere('v.group_id', $group))
            ->orderBy('v.id')->pluck('v.id')->map(fn ($id) => (int) $id)->all();
    }

    public function snapshot(int $version): array
    {
        $row = DB::table('question_versions as v')->join('question_categories as c', 'c.id', '=', 'v.category_id')
            ->where('v.id', $version)->whereNotNull('v.published_at')->first(['v.id', 'v.prompt', 'v.difficulty', 'v.question_type', 'v.prompt_file_id', 'c.name as category_label']);
        abort_if($row === null, 409, 'Question version unavailable.');
        $options = DB::table('question_options')->where('question_version_id', $version)->orderBy('ordinal')->get(['label', 'is_correct', 'file_id'])->map(fn ($o) => ['label' => (string) $o->label, 'is_correct' => (bool) $o->is_correct, 'file_id' => $o->file_id])->all();
        abort_unless(count($options) >= 2 && count(array_filter($options, fn ($o) => $o['is_correct'])) === 1, 409);

        return [...(array) $row, 'options' => $options];
    }
}
