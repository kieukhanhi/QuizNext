<?php

namespace App\Shared\Http;

use App\Modules\Assessment\Http\AssessmentController;
use App\Modules\Evaluation\Http\EvaluationController;
use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Identity\Http\AccountController;
use App\Modules\Notification\Http\NotificationController;
use App\Modules\Organization\Http\CatalogController;
use App\Modules\Organization\Http\EmployeeController;
use App\Modules\Organization\Http\ManagerLinkController;
use App\Modules\Passport\Http\PassportController;
use App\Modules\Performance\Http\PerformanceController;
use App\Modules\QuestionBank\Http\CategoryController;
use App\Modules\QuestionBank\Http\QuestionController;
use App\Modules\Quiz\Http\QuizController;
use App\Modules\Scoring\Http\RuleController;
use App\Modules\Support\Http\SupportController;
use App\Modules\Workflow\Http\WorkflowController;
use App\Shared\Infrastructure\AuditWriter;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class CsvBatchController
{
    // Closed allowlist of existing business commands. Never accept a table,
    // controller, column or permission from a CSV or request parameter.
    private const SPECS = [
        'units' => ['code,name,state,parent_code', CatalogController::class, 'save', '/admin/catalogs', 'organization.manage', 'org_units', ['parent_code' => ['org_units', 'parent_id']], ['kind' => 'units']],
        'positions' => ['code,name,state', CatalogController::class, 'save', '/admin/catalogs', 'organization.manage', 'positions', [], ['kind' => 'positions']],
        'groups' => ['code,name,state,level', CatalogController::class, 'save', '/admin/catalogs', 'organization.manage', 'employee_groups', [], ['kind' => 'groups']],
        'employees' => ['code,full_name,employment_status,unit_code,position_code,group_code,location', EmployeeController::class, 'store', '/admin/employees', 'organization.manage', 'employees', ['unit_code' => ['org_units', 'org_unit_id'], 'position_code' => ['positions', 'position_id'], 'group_code' => ['employee_groups', 'group_id']], []],
        'managers' => ['employee_code,manager_code,relation_type', ManagerLinkController::class, 'store', '/admin/manager-links', 'organization.manage', null, ['employee_code' => ['employees', 'employee_id'], 'manager_code' => ['employees', 'manager_id']], []],
        'accounts' => ['employee_code,login,email,verified', AccountController::class, 'store', '/admin/accounts', 'identity.manage', null, ['employee_code' => ['employees', 'employee_id']], []],
        'cycles' => ['code,name,starts_at,ends_at,components', EvaluationController::class, 'store', '/evaluations', 'evaluation.manage', null, [], []],
        'participants' => ['cycle_code,employee_code', EvaluationController::class, 'enroll', '/evaluations', 'evaluation.manage', null, ['cycle_code' => ['evaluation_cycles', 'cycle_id'], 'employee_code' => ['employees', 'employee_id']], []],
        'categories' => ['code,name', CategoryController::class, 'store', '/question-bank/categories', 'question_bank.manage', null, [], []],
        'questions' => ['code,category_code,difficulty,prompt,option_a,option_b,option_c,option_d,correct', QuestionController::class, 'import', '/question-bank', 'question_bank.manage', null, [], []],
        'exams' => ['cycle_code,code,name,group_code,duration_minutes,opens_at,closes_at,rules', QuizController::class, 'publish', '/quiz/exams', 'quiz.manage', null, ['cycle_code' => ['evaluation_cycles', 'cycle_id'], 'group_code' => ['employee_groups', 'group_id']], []],
        'criteria' => ['code,name,criteria', AssessmentController::class, 'publish', '/assessment/templates', 'assessment.manage', null, [], []],
        'assignments' => ['participant_id,template_version_id,reviewer_id', AssessmentController::class, 'assign', '/assessment', 'assessment.manage', null, [], []],
        'performance' => ['employee_code,score,revision,reason', PerformanceController::class, 'import', '/performance', 'performance.manage', null, [], []],
        'passport-tasks' => ['code,name,description,note,feedback_required,assigned_admin_id,group_ids', PassportController::class, 'task', '/passport/catalog', 'passport.manage', null, [], []],
        'passport-periods' => ['year,period_no,name,starts_at,ends_at,minimum_confirmed,reminder_days,approval_reference,task_version_ids', PassportController::class, 'period', '/passport/catalog', 'passport.manage', null, [], []],
        'help' => ['title,body,group_ids', SupportController::class, 'article', '/support', 'support.manage', null, [], []],
        'scoring' => ['code,name,definition', RuleController::class, 'draft', '/scoring/rules', 'scoring.manage', null, [], []],
        'workflows' => ['code,name,steps', WorkflowController::class, 'draft', '/scoring/workflows', 'workflow.manage', null, [], []],
        'notification' => ['code,revision,subject,body', NotificationController::class, 'template', '/notifications/manage', 'notification.manage', null, [], []],
    ];

    private const JSON_FIELDS = ['components', 'rules', 'criteria', 'group_ids', 'task_version_ids', 'definition', 'steps'];

    private function allowed(int $actor, string $kind, AccessControl $access): bool
    {
        return isset(self::SPECS[$kind])
            && $access->global($actor, self::SPECS[$kind][4])
            && ($kind !== 'employees' || $access->global($actor, 'organization.import'));
    }

    public function index(Request $request, AccessControl $access): Response
    {
        $actor = (int) $request->user()->getAuthIdentifier();
        $kinds = array_values(array_filter(array_keys(self::SPECS), fn ($kind) => $this->allowed($actor, $kind, $access)));
        abort_if($kinds === [], 403);
        $history = DB::table('audit_logs')->where('action', 'like', '%.csv_batch_import')
            ->where('actor_id', $actor)->whereIn('resource_type', $kinds)->where('outcome', 'success');
        $counts = (clone $history)->selectRaw('resource_type, count(*) as total')->groupBy('resource_type')->pluck('total', 'resource_type');

        return Inertia::render('Admin/ImportCenter', [
            'kinds' => $kinds,
            'counts' => $counts,
            'questionCategories' => in_array('questions', $kinds, true) ? DB::table('question_categories')->where('state', 'active')->orderBy('code')->get(['id', 'code', 'name']) : [],
            'history' => $history->orderByDesc('id')->paginate(20, ['id', 'occurred_at', 'resource_type', 'resource_id'])->withQueryString(),
        ]);
    }

    public function preview(Request $request, string $kind, AccessControl $access): JsonResponse
    {
        abort_unless(isset(self::SPECS[$kind]), 404);
        abort_unless($this->allowed((int) $request->user()->getAuthIdentifier(), $kind, $access), 403);
        $request->validate(['file' => ['required', 'file', 'extensions:csv', 'max:2048'], 'cycle_id' => [$kind === 'performance' ? 'required' : 'nullable', 'integer', 'min:1']]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $rows = $kind === 'questions' ? $this->questionRows($request, $file, $access) : $this->read($file, explode(',', self::SPECS[$kind][0]));
        $this->checkSpecialLimit($kind, $file, $rows);
        if ($kind === 'performance') {
            $row = $this->rowRequest($request, ['cycle_id' => $request->input('cycle_id'), 'csv' => $this->rawCsv($file)]);
            $result = app()->call([app(PerformanceController::class), 'preview'], ['request' => $row]);
            $preview = $result->getData(true);
        }

        return response()->json([
            'total' => count($rows),
            'rows' => array_slice($rows, 0, 5),
            'digest' => $this->digest($kind, $file, $request),
            'performance_digest' => $preview['digest'] ?? null,
        ], 200, ['Cache-Control' => 'no-store, private']);
    }

    private function questionData(Request $request, UploadedFile $file): array
    {
        return ['csv' => $this->rawCsv($file), 'category_mode' => $request->input('category_mode'), 'category_id' => $request->input('category_id')];
    }

    private function questionRows(Request $request, UploadedFile $file, AccessControl $access): array
    {
        $rows = app(QuestionController::class)->csvRows($this->rowRequest($request, $this->questionData($request, $file)), $access);

        return array_column($rows, 'preview');
    }

    private function rawCsv(UploadedFile $file): string
    {
        $raw = file_get_contents($file->getPathname());
        abort_if($raw === false, 422);

        return preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    }

    private function digest(string $kind, UploadedFile $file, Request $request): string
    {
        $context = match ($kind) {
            'performance' => (string) $request->input('cycle_id'),
            'questions' => json_encode([$request->input('category_mode') ?? 'auto', $request->input('category_id')], JSON_THROW_ON_ERROR),
            default => '',
        };

        return hash('sha256', $kind."\n".$context."\n".$this->rawCsv($file));
    }

    private function checkSpecialLimit(string $kind, UploadedFile $file, array $rows): void
    {
        if (in_array($kind, ['questions', 'performance'], true) && (count($rows) > 100 || mb_strlen($this->rawCsv($file)) > 200000)) {
            $this->fail(1, 'Tối đa 100 dòng và 200.000 ký tự cho loại dữ liệu này.');
        }
    }

    private function rowRequest(Request $request, array $data): Request
    {
        $row = Request::create($request->path(), 'POST', $data);
        $row->setUserResolver($request->getUserResolver());
        $row->setLaravelSession($request->session());

        return $row;
    }

    public function store(Request $request, string $kind, AccessControl $access, AuditWriter $audit): RedirectResponse
    {
        abort_unless(isset(self::SPECS[$kind]), 404);
        [$header, $controller, $method, $redirect, $permission, $table, $references, $parameters] = self::SPECS[$kind];
        $actor = (int) $request->user()->getAuthIdentifier();
        abort_unless($access->global($actor, $permission), 403);
        if ($kind === 'employees') {
            abort_unless($access->global($actor, 'organization.import'), 403);
        }
        $input = $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'max:2048'],
            'confirmed' => ['accepted'],
            'update_existing' => ['required', 'boolean'],
            'current_password' => [$kind === 'accounts' ? 'required' : 'nullable', 'string', 'max:256'],
            'center' => ['sometimes', 'boolean'],
            'digest' => ['nullable', 'regex:/^[a-f0-9]{64}$/D'],
            'performance_digest' => [$kind === 'performance' ? 'required' : 'nullable', 'regex:/^[a-f0-9]{64}$/D'],
            'cycle_id' => [$kind === 'performance' ? 'required' : 'nullable', 'integer', 'min:1'],
        ]);
        $update = (bool) $input['update_existing'];
        if ($update && $table === null) {
            $this->fail(1, 'Chức năng này chỉ cho phép thêm mới.');
        }
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $rows = $kind === 'questions' ? $this->questionRows($request, $file, $access) : $this->read($file, explode(',', $header));
        $this->checkSpecialLimit($kind, $file, $rows);
        if (($request->boolean('center') || in_array($kind, ['questions', 'performance'], true)) && ! hash_equals($this->digest($kind, $file, $request), (string) $request->input('digest'))) {
            $this->fail(1, 'File hoặc kỳ đã thay đổi; cần xem trước lại.');
        }
        try {
            DB::transaction(function () use ($rows, $kind, $request, $controller, $method, $table, $references, $parameters, $update, $access, $actor, $permission, $audit, $file): void {
                abort_unless($access->global($actor, $permission), 403);
                if (in_array($kind, ['questions', 'performance'], true)) {
                    $data = ['csv' => $this->rawCsv($file)];
                    if ($kind === 'questions') {
                        $data = $this->questionData($request, $file);
                    }
                    if ($kind === 'performance') {
                        $data = [...$data, 'cycle_id' => $request->input('cycle_id'), 'confirmed' => true, 'digest' => $request->input('performance_digest')];
                    }
                    app()->call([app($controller), $method], ['request' => $this->rowRequest($request, $data)]);
                } else {
                    $this->applyRows($rows, $kind, $request, $controller, $method, $table, $references, $parameters, $update);
                }
                $audit->record($actor, explode('.', $permission)[0].'.csv_batch_import', $kind, (string) count($rows));
            });
        } catch (\Throwable $e) {
            $request->session()->forget('status');
            throw $e;
        }

        return redirect($request->boolean('center') ? '/admin/import-center' : $redirect)->with('status', 'Nhập CSV thành công: '.count($rows).' bản ghi đã được xử lý.');
    }

    private function applyRows(array $rows, string $kind, Request $request, string $controller, string $method, ?string $table, array $references, array $parameters, bool $update): void
    {
        foreach ($rows as $offset => $data) {
            $line = $offset + 2;
            try {
                foreach ($references as $field => [$lookup, $target]) {
                    $code = $data[$field];
                    unset($data[$field]);
                    if ($code === null) {
                        $data[$target] = null;
                    } else {
                        $id = DB::table($lookup)->where('code', $code)->value('id');
                        if ($id === null) {
                            $this->fail($line, 'Không tìm thấy mã tham chiếu '.$field.'.');
                        }
                        $data[$target] = (int) $id;
                    }
                }
                foreach (self::JSON_FIELDS as $field) {
                    if (array_key_exists($field, $data)) {
                        $decoded = json_decode((string) $data[$field], true, 32, JSON_THROW_ON_ERROR);
                        if (! is_array($decoded)) {
                            $this->fail($line, 'JSON không hợp lệ: '.$field.'.');
                        }
                        $data[$field] = $decoded;
                    }
                }
                $args = $parameters;
                $action = $method;
                if ($table !== null && $update && $data['code'] !== null) {
                    $id = DB::table($table)->where('code', $data['code'])->lockForUpdate()->value('id');
                    if ($id !== null) {
                        if ($kind === 'employees') {
                            $args['employee'] = (int) $id;
                            $action = 'update';
                        } else {
                            $args['id'] = (int) $id;
                        }
                    }
                }
                if ($kind === 'participants') {
                    $args['cycle'] = $data['cycle_id'];
                    $data = ['employee_ids' => [$data['employee_id']]];
                    if ($args['cycle'] === null) {
                        $this->fail($line, 'Thiếu mã kỳ đánh giá.');
                    }
                }
                if ($kind === 'accounts') {
                    $data['current_password'] = $request->input('current_password');
                }
                if (in_array($kind, ['criteria', 'passport-tasks', 'notification'], true)) {
                    $data['confirmed'] = true;
                }
                if ($kind === 'exams') {
                    $data['mode'] = 'draft';
                }
                if ($kind === 'help') {
                    $data['publish'] = false;
                }
                if ($kind === 'notification') {
                    $data['activate'] = false;
                }
                // Invoke existing validated controllers and services, with
                // the actual authenticated user; never fabricate identity.
                $row = $this->rowRequest($request, $data);
                app()->call([app($controller), $action], ['request' => $row, ...$args]);
            } catch (ValidationException $e) {
                $fields = implode(', ', array_keys($e->errors()));
                $this->fail($line, 'Dữ liệu không hợp lệ: '.mb_substr($fields, 0, 200).'.');
            } catch (\JsonException) {
                $this->fail($line, 'JSON không hợp lệ.');
            } catch (QueryException) {
                $this->fail($line, 'Vi phạm ràng buộc hoặc mã trùng.');
            } catch (HttpExceptionInterface $e) {
                if ($e->getStatusCode() === 403) {
                    throw $e;
                }
                $this->fail($line, 'Không đáp ứng điều kiện nghiệp vụ ('.$e->getStatusCode().').');
            }
        }
    }

    private function read(UploadedFile $file, array $expected): array
    {
        $handle = fopen($file->getPathname(), 'r');
        abort_if($handle === false, 422);
        $rows = [];
        $seen = [];
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if (is_array($header)) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            }
            if ($header !== $expected) {
                $this->fail(1, 'Header bắt buộc: '.implode(',', $expected));
            }
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $line = count($rows) + 2;
                if (count($row) !== count($expected) || count($rows) >= 1000
                    || ! mb_check_encoding(implode('', $row), 'UTF-8') || str_contains(implode('', $row), "\0")) {
                    $this->fail($line, 'Sai số cột, mã hóa hoặc vượt 1000 dòng.');
                }
                $data = array_combine($expected, array_map(static function ($value): ?string {
                    $value = (string) $value;

                    return trim($value) === '' ? null : $value;
                }, $row));
                // A repeated primary business key would make batch updates
                // ambiguous; cycle+code is the exam key.
                if (isset($data['code'])) {
                    $key = strtoupper(trim((string) ($data['cycle_code'] ?? ''))).'|'.strtoupper(trim($data['code']));
                    if (isset($seen[$key])) {
                        $this->fail($line, 'Trùng mã trong cùng file.');
                    }
                    $seen[$key] = true;
                }
                $rows[] = $data;
            }
        } finally {
            fclose($handle);
        }
        if ($rows === []) {
            $this->fail(2, 'File không có dữ liệu.');
        }

        return $rows;
    }

    private function fail(int $line, string $message): never
    {
        throw ValidationException::withMessages(['file' => "Dòng CSV $line: $message Không lưu bản ghi nào."]);
    }
}
