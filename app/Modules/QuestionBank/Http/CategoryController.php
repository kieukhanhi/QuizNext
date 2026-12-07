<?php

namespace App\Modules\QuestionBank\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class CategoryController
{
    private function actor(Request $request, AccessControl $access): int
    {
        $id = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($id, 'question_bank.manage'), 403);

        return $id;
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $this->actor($request, $access);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $counts = DB::table('question_versions as v')
            ->whereRaw('v.revision = (select max(revision) from question_versions where question_id = v.question_id)')
            ->groupBy('v.category_id')->selectRaw('v.category_id, count(*) as total');
        $query = DB::table('question_categories as c')->leftJoinSub($counts, 'counts', 'counts.category_id', '=', 'c.id');
        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->where('c.code', 'like', $search)->orWhere('c.name', 'like', $search));
        }

        return Inertia::render('Quiz/Categories', [
            'categories' => $query->orderBy('c.code')->paginate(25, ['c.id', 'c.code', 'c.name', 'c.state', DB::raw('coalesce(counts.total, 0) as question_count')])->withQueryString(),
            'search' => $filters['search'] ?? '',
        ]);
    }

    public function store(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate(['code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', 'unique:question_categories,code'], 'name' => ['required', 'string', 'max:255']]);
        DB::transaction(function () use ($actor, $input, $audit): void {
            $id = DB::table('question_categories')->insertGetId([...$input, 'state' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $audit->record($actor, 'question_bank.category_create', 'category', (string) $id);
        });

        return redirect('/question-bank/categories')->with('status', 'Đã tạo chủ đề.');
    }

    public function update(Request $request, int $category, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('question_categories', 'code')->ignore($category)],
            'name' => ['required', 'string', 'max:255'],
            'state' => ['required', 'in:active,inactive'],
        ]);
        DB::transaction(function () use ($actor, $category, $input, $audit): void {
            abort_unless(DB::table('question_categories')->where('id', $category)->lockForUpdate()->first() !== null, 404);
            DB::table('question_categories')->where('id', $category)->update([...$input, 'updated_at' => now('UTC')]);
            $audit->record($actor, 'question_bank.category_update', 'category', (string) $category);
        });

        return redirect('/question-bank/categories')->with('status', 'Đã cập nhật chủ đề.');
    }
}
