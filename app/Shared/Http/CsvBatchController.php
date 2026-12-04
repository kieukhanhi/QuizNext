<?php

namespace App\Shared\Http;

use App\Modules\Assessment\Http\AssessmentController;
use App\Modules\Evaluation\Http\EvaluationController;
use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Identity\Http\AccountController;
use App\Modules\Notification\Http\NotificationController;
use App\Modules\Organization\Http\CatalogController;
use App\Modules\Organization\Http\EmployeeController;
use App\Modules\Passport\Http\PassportController;
use App\Modules\QuestionBank\Http\QuestionController;
use App\Modules\Quiz\Http\QuizController;
use App\Modules\Scoring\Http\RuleController;
use App\Modules\Support\Http\SupportController;
use App\Modules\Workflow\Http\WorkflowController;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
        'managers' => ['employee_code,manager_code,relation_type', CatalogController::class, 'manager', '/admin/catalogs', 'organization.manage', null, ['employee_code' => ['employees', 'employee_id'], 'manager_code' => ['employees', 'manager_id']], []],
        'accounts' => ['employee_code,login,email,verified', AccountController::class, 'store', '/admin/accounts', 'identity.manage', null, ['employee_code' => ['employees', 'employee_id']], []],
        'cycles' => ['code,name,starts_at,ends_at,components', EvaluationController::class, 'store', '/evaluations', 'evaluation.manage', null, [], []],
        'participants' => ['cycle_code,employee_code', EvaluationController::class, 'enroll', '/evaluations', 'evaluation.manage', null, ['cycle_code' => ['evaluation_cycles', 'cycle_id'], 'employee_code' => ['employees', 'employee_id']], []],
        'categories' => ['code,name', QuestionController::class, 'category', '/question-bank', 'question_bank.manage', null, [], []],
        'exams' => ['cycle_code,code,name,group_code,duration_minutes,opens_at,closes_at,rules', QuizController::class, 'publish', '/quiz/exams', 'quiz.manage', null, ['cycle_code' => ['evaluation_cycles', 'cycle_id'], 'group_code' => ['employee_groups', 'group_id']], []],
        'criteria' => ['code,name,criteria', AssessmentController::class, 'publish', '/assessment/templates', 'assessment.manage', null, [], []],
        'assignments' => ['participant_id,template_version_id,reviewer_id', AssessmentController::class, 'assign', '/assessment', 'assessment.manage', null, [], []],
        'passport-tasks' => ['code,name,description,note,feedback_required,assigned_admin_id,group_ids', PassportController::class, 'task', '/passport/catalog', 'passport.manage', null, [], []],
        'passport-periods' => ['year,period_no,name,starts_at,ends_at,minimum_confirmed,reminder_days,approval_reference,task_version_ids', PassportController::class, 'period', '/passport/catalog', 'passport.manage', null, [], []],
        'help' => ['title,body,group_ids', SupportController::class, 'article', '/support', 'support.manage', null, [], []],
        'scoring' => ['code,name,definition', RuleController::class, 'draft', '/scoring/rules', 'scoring.manage', null, [], []],
        'workflows' => ['code,name,steps', WorkflowController::class, 'draft', '/scoring/workflows', 'workflow.manage', null, [], []],
        'notification' => ['code,revision,subject,body', NotificationController::class, 'template', '/notifications/manage', 'notification.manage', null, [], []],
    ];

    private const JSON_FIELDS = ['components', 'rules', 'criteria', 'group_ids', 'task_version_ids', 'definition', 'steps'];

    public function store(Request $request, string $kind, AccessControl $access): RedirectResponse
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
        ]);
        $update = (bool) $input['update_existing'];
        if ($update && $table === null) {
            $this->fail(1, 'Chức năng này chỉ cho phép thêm mới.');
        }
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $rows = $this->read($file, explode(',', $header));
        try {
            DB::transaction(function () use ($rows, $kind, $request, $controller, $method, $table, $references, $parameters, $update, $access, $actor, $permission): void {
                abort_unless($access->global($actor, $permission), 403);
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
                        $row = Request::create($request->path(), 'POST', $data);
                        $row->setUserResolver($request->getUserResolver());
                        $row->setLaravelSession($request->session());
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
            });
        } catch (\Throwable $e) {
            // Individual controllers may flash success; remove it on rollback.
            $request->session()->forget('status');
            throw $e;
        }

        return redirect($redirect)->with('status', 'Đã xử lý '.count($rows).' dòng CSV.');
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
