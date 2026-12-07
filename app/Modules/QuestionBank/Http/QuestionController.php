<?php

namespace App\Modules\QuestionBank\Http;

use App\Modules\Identity\Contracts\AccessControl;
use App\Shared\Infrastructure\AuditWriter;
use App\Shared\Infrastructure\QuizImageStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class QuestionController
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
        $filter = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $query = DB::table('questions as q')->join('question_versions as v', 'v.question_id', '=', 'q.id')
            ->whereRaw('v.revision = (select max(revision) from question_versions where question_id = q.id)');
        if (! empty($filter['search'])) {
            $query->where('q.code', 'like', '%'.$filter['search'].'%');
        }

        return Inertia::render('Quiz/Bank', [
            'questions' => $query->orderByDesc('q.id')->paginate(20, ['q.id', 'q.code', 'q.state', 'v.revision', 'v.prompt', 'v.difficulty'])->withQueryString(),
            'categories' => DB::table('question_categories')->orderBy('code')->get(['id', 'code', 'name', 'state']),
            'groups' => DB::table('employee_groups')->where('state', 'active')->orderBy('code')->get(['id', 'name']),
            'images' => app(QuizImageStore::class)->catalog(),
            'search' => $filter['search'] ?? '',
        ]);
    }

    public function categories(Request $request, AccessControl $access): Response
    {
        $this->actor($request, $access);

        return Inertia::render('Quiz/Categories', ['categories' => DB::table('question_categories')->orderBy('code')->get(['id', 'code', 'name', 'state'])]);
    }

    public function category(Request $request, AccessControl $access, AuditWriter $audit, ?int $category = null): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('question_categories', 'code')->ignore($category)],
            'name' => ['required', 'string', 'max:255'],
            'state' => ['sometimes', 'in:active,inactive'],
        ]);
        DB::transaction(function () use ($actor, $input, $audit, $category): void {
            $now = now('UTC');
            $data = ['code' => $input['code'], 'name' => $input['name'], 'state' => $input['state'] ?? 'active', 'updated_at' => $now];
            if ($category === null) {
                $id = (int) DB::table('question_categories')->insertGetId([...$data, 'created_at' => $now]);
            } else {
                abort_unless(DB::table('question_categories')->where('id', $category)->lockForUpdate()->exists(), 404);
                DB::table('question_categories')->where('id', $category)->update($data);
                $id = $category;
            }
            $audit->record($actor, $category === null ? 'question_bank.category_create' : 'question_bank.category_update', 'category', (string) $id);
        });

        return redirect('/question-bank/categories')->with('status', $category === null ? 'Đã tạo chủ đề.' : 'Đã cập nhật chủ đề.');
    }

    private function rules(?int $question = null): array
    {
        return [
            'code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('questions', 'code')->ignore($question)],
            'category_id' => ['required', 'integer', Rule::exists('question_categories', 'id')->where('state', 'active')],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            'group_id' => ['nullable', 'integer', Rule::exists('employee_groups', 'id')->where('state', 'active')],
            'prompt_file_id' => ['nullable', 'integer', 'min:1'],
            'prompt' => ['required', 'string', 'max:10000'],
            'options' => ['required', 'array', 'list', 'min:2', 'max:6'],
            'options.*' => ['required', 'string', 'max:2000', 'distinct'],
            'correct' => ['required', 'integer', 'min:0', 'max:5'],
            'revision' => ['nullable', 'integer', 'min:1'],
        ];
    }

    private function saveQuestion(array $input, int $actor, AuditWriter $audit, ?int $id = null): void
    {
        if (! array_key_exists((int) $input['correct'], $input['options'])) {
            throw ValidationException::withMessages(['correct' => 'Chọn đúng một đáp án trong danh sách.']);
        }
        if (isset($input['prompt_file_id'])) {
            app(QuizImageStore::class)->requireReady((int) $input['prompt_file_id']);
        }
        $now = now('UTC');
        $revision = 1;
        if ($id === null) {
            $id = (int) DB::table('questions')->insertGetId(['code' => $input['code'], 'state' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        } else {
            $question = DB::table('questions')->where('id', $id)->lockForUpdate()->first();
            abort_if($question === null, 404);
            $last = DB::table('question_versions')->where('question_id', $id)->max('revision');
            if ((int) $last !== (int) ($input['revision'] ?? 0)) {
                throw ValidationException::withMessages(['revision' => 'Phiên bản đã thay đổi. Hãy tải lại.']);
            }
            $revision = (int) $last + 1;
            DB::table('questions')->where('id', $id)->update(['code' => $input['code'], 'state' => 'active', 'updated_at' => $now]);
            DB::table('question_versions')->where('question_id', $id)->where('state', 'published')->update(['state' => 'retired', 'updated_at' => $now]);
        }
        $version = DB::table('question_versions')->insertGetId(['question_id' => $id, 'revision' => $revision, 'category_id' => $input['category_id'], 'group_id' => $input['group_id'] ?? null, 'difficulty' => $input['difficulty'], 'question_type' => 'single_choice', 'prompt' => $input['prompt'], 'explanation' => null, 'prompt_file_id' => $input['prompt_file_id'] ?? null, 'state' => 'published', 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        foreach ($input['options'] as $index => $label) {
            DB::table('question_options')->insert(['question_version_id' => $version, 'ordinal' => $index + 1, 'label' => $label, 'is_correct' => $index === (int) $input['correct'], 'file_id' => null, 'created_at' => $now, 'updated_at' => $now]);
        }
        $audit->record($actor, 'question_bank.publish_version', 'question', (string) $id);
    }

    public function store(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate($this->rules());
        DB::transaction(fn () => $this->saveQuestion($input, $actor, $audit));

        return redirect('/question-bank')->with('status', 'Đã công bố câu hỏi.');
    }

    public function show(Request $request, int $question, AccessControl $access): Response
    {
        $this->actor($request, $access);
        $row = DB::table('questions')->where('id', $question)->first();
        abort_if($row === null, 404);
        $version = DB::table('question_versions')->where('question_id', $question)->orderByDesc('revision')->first();
        abort_if($version === null, 404);
        $options = DB::table('question_options')->where('question_version_id', $version->id)->orderBy('ordinal')->get(['label', 'is_correct']);

        return Inertia::render('Quiz/QuestionEdit', ['question' => $row, 'version' => $version, 'options' => $options, 'categories' => DB::table('question_categories')->where('state', 'active')->orderBy('code')->get(['id', 'name']), 'groups' => DB::table('employee_groups')->where('state', 'active')->orderBy('code')->get(['id', 'name']), 'images' => app(QuizImageStore::class)->catalog(), 'history' => DB::table('question_versions')->where('question_id', $question)->orderByDesc('revision')->get(['revision', 'state', 'published_at'])]);
    }

    public function update(Request $request, int $question, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate($this->rules($question));
        DB::transaction(fn () => $this->saveQuestion($input, $actor, $audit, $question));

        return redirect('/question-bank/'.$question)->with('status', 'Đã công bố phiên bản mới.');
    }

    public function retire(Request $request, int $question, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        DB::transaction(function () use ($question, $actor, $audit): void {
            abort_unless(DB::table('questions')->where('id', $question)->lockForUpdate()->first() !== null, 404);
            DB::table('questions')->where('id', $question)->update(['state' => 'retired', 'updated_at' => now()]);
            $audit->record($actor, 'question_bank.retire', 'question', (string) $question);
        });

        return redirect('/question-bank')->with('status', 'Đã ngừng sử dụng cho đề mới.');
    }

    public function uploadImage(Request $request, AccessControl $access, QuizImageStore $images): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $request->validate(['image' => ['required', 'file', 'max:5120', 'mimes:png,jpg,jpeg']]);
        $file = $request->file('image');
        abort_unless($file instanceof UploadedFile, 422);
        $images->upload($actor, $file);

        return redirect('/question-bank')->with('status', 'Đã lưu ảnh raster kiểm thử.');
    }

    public function image(Request $request, int $file, AccessControl $access, QuizImageStore $images): HttpResponse
    {
        $this->actor($request, $access);

        return $images->response($file);
    }

    public function import(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $input = $request->validate([
            'csv' => ['required', 'string', 'max:200000'],
            'category_id' => ['nullable', 'integer', Rule::exists('question_categories', 'id')->where('state', 'active')],
        ]);
        $stream = fopen('php://temp', 'w+');
        abort_if($stream === false, 500);
        fwrite($stream, $input['csv']);
        rewind($stream);
        $rows = [];
        try {
            $header = fgetcsv($stream, 0, ',', '"', '');
            if (is_array($header)) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            }
            $tail = ['difficulty', 'prompt', 'option_a', 'option_b', 'option_c', 'option_d', 'correct'];
            $mode = null;
            if ($header === ['code', 'category_id', ...$tail]) {
                $mode = 'id';
            } elseif ($header === ['code', 'category_code', ...$tail]) {
                $mode = 'code';
            } elseif ($header === ['code', ...$tail]) {
                $mode = 'selected';
            }
            if ($mode === null || ($mode === 'selected' && empty($input['category_id']))) {
                throw ValidationException::withMessages(['csv' => 'Header CSV không đúng mẫu hoặc chưa chọn chủ đề nhập.']);
            }
            $categoryByCode = DB::table('question_categories')->where('state', 'active')->pluck('id', 'code')->all();
            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $expected = $mode === 'selected' ? 8 : 9;
                $answer = strtoupper(trim((string) ($row[$expected - 1] ?? '')));
                if (count($row) !== $expected || count($rows) >= 100 || ! mb_check_encoding(implode('', $row), 'UTF-8') || ! in_array($answer, ['A', 'B', 'C', 'D'], true)) {
                    throw ValidationException::withMessages(['csv' => 'Dòng CSV không hợp lệ hoặc vượt 100 câu.']);
                }
                $category = match ($mode) {
                    'id' => $row[1],
                    'code' => $categoryByCode[trim($row[1])] ?? null,
                    default => $input['category_id'],
                };
                if ($category === null) {
                    throw ValidationException::withMessages(['csv' => 'Mã chủ đề trong CSV không tồn tại hoặc đã ngừng sử dụng.']);
                }
                $offset = $mode === 'selected' ? 0 : 1;
                $rows[] = [
                    'code' => trim($row[0]),
                    'category_id' => $category,
                    'difficulty' => trim($row[1 + $offset]),
                    'prompt' => $row[2 + $offset],
                    'options' => array_slice($row, 3 + $offset, 4),
                    'correct' => ord($answer) - 65,
                ];
            }
        } finally {
            fclose($stream);
        }
        if ($rows === [] || count(array_unique(array_column($rows, 'code'))) !== count($rows)) {
            throw ValidationException::withMessages(['csv' => 'Danh sách rỗng hoặc trùng mã câu hỏi.']);
        }
        DB::transaction(function () use ($rows, $actor, $audit): void {
            foreach ($rows as $row) {
                $this->saveQuestion(Validator::make($row, $this->rules())->validate(), $actor, $audit);
            }
        });

        return redirect('/question-bank')->with('status', 'Đã nhập thành công '.count($rows).' câu hỏi.');
    }
}
