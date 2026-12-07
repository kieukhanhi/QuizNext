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
        $filter = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'category_id' => ['nullable', 'integer', 'exists:question_categories,id']]);
        $query = DB::table('questions as q')->join('question_versions as v', 'v.question_id', '=', 'q.id')
            ->join('question_categories as c', 'c.id', '=', 'v.category_id')
            ->whereRaw('v.revision = (select max(revision) from question_versions where question_id = q.id)');
        if (! empty($filter['search'])) {
            $query->where('q.code', 'like', '%'.$filter['search'].'%');
        }

        if (isset($filter['category_id'])) {
            $query->where('v.category_id', $filter['category_id']);
        }

        return Inertia::render('Quiz/Bank', [
            'questions' => $query->orderByDesc('q.id')->paginate(20, ['q.id', 'q.code', 'q.state', 'v.revision', 'v.prompt', 'v.difficulty', 'c.name as category_name'])->withQueryString(),
            'categories' => DB::table('question_categories')->orderBy('code')->get(['id', 'code', 'name', 'state']),
            'groups' => DB::table('employee_groups')->where('state', 'active')->orderBy('code')->get(['id', 'name']),
            'images' => app(QuizImageStore::class)->catalog(),
            'search' => $filter['search'] ?? '',
            'categoryId' => isset($filter['category_id']) ? (int) $filter['category_id'] : null,
        ]);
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

    public function csvRows(Request $request, AccessControl $access): array
    {
        $this->actor($request, $access);
        $input = $request->validate([
            'csv' => ['required', 'string', 'max:200000'],
            'category_mode' => ['nullable', 'in:auto,manual'],
            'category_id' => ['required_if:category_mode,manual', 'nullable', 'integer', 'min:1'],
        ]);
        $manual = ($input['category_mode'] ?? 'auto') === 'manual';
        if (! $manual && isset($input['category_id'])) {
            throw ValidationException::withMessages(['category_id' => 'Chỉ chọn chủ đề khi dùng chế độ thủ công.']);
        }
        $categories = DB::table('question_categories')->where('state', 'active')->get(['id', 'code', 'name']);
        $byId = $categories->keyBy('id');
        $byCode = $categories->keyBy('code');
        $chosen = $manual ? $byId->get((int) $input['category_id']) : null;
        if ($manual && $chosen === null) {
            throw ValidationException::withMessages(['category_id' => 'Chủ đề đã chọn không tồn tại hoặc ngừng sử dụng.']);
        }
        $stream = fopen('php://temp', 'w+');
        abort_if($stream === false, 500);
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $input['csv']) ?? $input['csv']);
        rewind($stream);
        $rows = [];
        $seen = [];
        $base = ['code', 'difficulty', 'prompt', 'option_a', 'option_b', 'option_c', 'option_d', 'correct'];
        try {
            $header = fgetcsv($stream, 0, ',', '"', '');
            $withCode = ['code', 'category_code', ...array_slice($base, 1)];
            $withId = ['code', 'category_id', ...array_slice($base, 1)];
            if ($header !== $withCode && $header !== $withId && (! $manual || $header !== $base)) {
                throw ValidationException::withMessages(['csv' => 'Header CSV không đúng mẫu của chế độ đã chọn.']);
            }
            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $line = count($rows) + 2;
                if (count($row) !== count($header) || count($rows) >= 100 || ! mb_check_encoding(implode('', $row), 'UTF-8') || str_contains(implode('', $row), "\0")) {
                    $this->csvError($line, 'Sai cấu trúc, mã hóa hoặc vượt 100 câu.');
                }
                $data = array_combine($header, $row);
                $code = trim((string) $data['code']);
                if (isset($seen[strtoupper($code)])) {
                    $this->csvError($line, 'Trùng mã câu hỏi.');
                }
                $seen[strtoupper($code)] = true;
                $reference = trim((string) ($data['category_code'] ?? $data['category_id'] ?? ''));
                $category = $chosen;
                if ($reference !== '') {
                    $resolved = $header === $withCode ? $byCode->get($reference) : (ctype_digit($reference) ? $byId->get((int) $reference) : null);
                    if ($resolved === null || ($manual && (int) $resolved->id !== (int) $chosen->id)) {
                        $this->csvError($line, 'Chủ đề không hợp lệ hoặc khác chủ đề đã chọn.');
                    }
                    $category = $resolved;
                }
                if ($category === null) {
                    $this->csvError($line, 'Thiếu chủ đề hợp lệ.');
                }
                if (! in_array($data['correct'], ['A', 'B', 'C', 'D'], true)) {
                    $this->csvError($line, 'Đáp án phải là A, B, C hoặc D.');
                }
                $candidate = ['code' => $code, 'category_id' => (int) $category->id, 'difficulty' => $data['difficulty'], 'prompt' => $data['prompt'], 'options' => [$data['option_a'], $data['option_b'], $data['option_c'], $data['option_d']], 'correct' => ord($data['correct']) - 65];
                $validator = Validator::make($candidate, $this->rules());
                if ($validator->fails()) {
                    $this->csvError($line, 'Dữ liệu không hợp lệ: '.implode(', ', array_keys($validator->errors()->toArray())).'.');
                }
                $rows[] = ['input' => $validator->validated(), 'preview' => ['code' => $code, 'category_code' => $category->code, 'category_name' => $category->name, 'difficulty' => $data['difficulty'], 'prompt' => $data['prompt'], 'option_a' => $data['option_a'], 'option_b' => $data['option_b'], 'option_c' => $data['option_c'], 'option_d' => $data['option_d'], 'correct' => $data['correct']]];
            }
        } finally {
            fclose($stream);
        }
        if ($rows === []) {
            $this->csvError(2, 'File không có câu hỏi.');
        }

        return $rows;
    }

    private function csvError(int $line, string $message): never
    {
        throw ValidationException::withMessages(['csv' => "Dòng CSV $line: $message Không lưu câu hỏi nào."]);
    }

    public function import(Request $request, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        $actor = $this->actor($request, $access);
        $count = DB::transaction(function () use ($request, $access, $actor, $audit): int {
            $rows = $this->csvRows($request, $access);
            foreach ($rows as $row) {
                $this->saveQuestion($row['input'], $actor, $audit);
            }

            return count($rows);
        });

        return redirect('/question-bank')->with('status', 'Nhập CSV thành công: '.$count.' câu hỏi.');
    }
}
