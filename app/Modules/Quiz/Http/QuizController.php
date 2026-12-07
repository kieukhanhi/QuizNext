<?php

namespace App\Modules\Quiz\Http;

use App\Modules\Evaluation\Contracts\QuizEligibility;
use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\QuestionBank\Contracts\QuestionPool;
use App\Modules\Quiz\Application\AttemptService;
use App\Modules\Quiz\Application\ExamService;
use App\Shared\Infrastructure\QuizImageStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class QuizController
{
    private function actor(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
    }

    private function employee(Request $request): int
    {
        $id = (int) $request->user()->employee_id;
        abort_unless($id > 0, 403);

        return $id;
    }

    private function manage(Request $request, AccessControl $access): int
    {
        $id = $this->actor($request);
        abort_unless($access->global($id, 'quiz.manage'), 403);

        return $id;
    }

    public function exams(Request $request, AccessControl $access): Response
    {
        $this->manage($request, $access);

        return Inertia::render('Quiz/Exams', [
            'exams' => DB::table('exams as e')->join('exam_versions as v', 'v.exam_id', '=', 'e.id')->whereRaw('v.revision = (select max(revision) from exam_versions where exam_id = e.id)')->orderByDesc('e.id')->paginate(20, ['e.id', 'e.code', 'e.name', 'e.cycle_id', 'v.id as version_id', 'v.revision', 'v.duration_seconds', 'v.opens_at', 'v.closes_at', 'v.state'])->through(fn ($e) => [...(array) $e, 'group_id' => DB::table('exam_version_groups')->where('exam_version_id', $e->version_id)->value('group_id'), 'rules' => DB::table('exam_rules')->where('exam_version_id', $e->version_id)->orderBy('id')->get(['category_id', 'difficulty', 'question_count'])]),
            'cycles' => DB::table('evaluation_cycles')->whereIn('state', ['scheduled', 'active'])->orderByDesc('id')->get(['id', 'code', 'name']),
            'categories' => DB::table('question_categories')->where('state', 'active')->orderBy('code')->get(['id', 'name']),
            'groups' => DB::table('employee_groups')->where('state', 'active')->orderBy('code')->get(['id', 'name']),
            'attempts' => DB::table('exam_attempts as a')->leftJoin('knowledge_results as r', 'r.attempt_id', '=', 'a.id')->where('a.origin', 'native')->orderByDesc('a.id')->paginate(25, ['a.id', 'a.participant_id', 'a.cycle_id', 'a.attempt_no', 'a.state', 'a.deadline_at', 'r.percentage'], 'attempt_page')->withQueryString(),
        ]);
    }

    public function publish(Request $request, AccessControl $access, ExamService $service, ?int $exam = null): RedirectResponse
    {
        $actor = $this->manage($request, $access);
        $input = $request->validate([
            'cycle_id' => ['required', 'integer', 'exists:evaluation_cycles,id'],
            'code' => ['required', 'regex:/^[A-Z0-9._-]{1,100}$/D', Rule::unique('exams', 'code')->where('cycle_id', $request->input('cycle_id'))->ignore($exam)],
            'name' => ['required', 'string', 'max:255'],
            'group_id' => ['nullable', 'integer', Rule::exists('employee_groups', 'id')->where('state', 'active')],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:480'],
            'opens_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'closes_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:opens_at'],
            'rules' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'rules.*' => ['required', 'array:category_id,difficulty,question_count'],
            'rules.*.category_id' => ['required', 'integer', 'exists:question_categories,id'],
            'rules.*.difficulty' => ['required', 'in:easy,medium,hard'],
            'rules.*.question_count' => ['required', 'integer', 'min:1', 'max:100'],
            'mode' => ['nullable', 'in:draft,publish'],
            'revision' => ['nullable', 'integer', 'min:1'],
            'confirmed' => $request->input('mode') === 'draft' ? ['nullable', 'boolean'] : ['accepted'],
        ]);
        $service->publish($actor, $input, $exam);

        return redirect('/quiz/exams')->with('status', ($input['mode'] ?? 'publish') === 'draft' ? 'Đã lưu phiên bản đề nháp.' : 'Đã công bố đề và đóng băng tập câu hỏi.');
    }

    public function preview(Request $request, int $exam, AccessControl $access, QuestionPool $pool): Response
    {
        $this->manage($request, $access);
        $row = DB::table('exams')->where('id', $exam)->first(['id', 'code', 'name', 'state']);
        abort_if($row === null, 404);
        $version = DB::table('exam_versions')->where('exam_id', $exam)->orderByDesc('revision')->first();
        abort_if($version === null, 404);
        $policy = json_decode((string) $version->policy, true, 512, JSON_THROW_ON_ERROR);
        $group = DB::table('exam_version_groups')->where('exam_version_id', $version->id)->value('group_id');
        $rules = DB::table('exam_rules')->where('exam_version_id', $version->id)->orderBy('id')->get();
        $samples = [];
        foreach ($rules as $index => $rule) {
            $ids = $version->state === 'draft' ? $pool->eligibleVersions((int) $rule->category_id, (string) $rule->difficulty, $group === null ? null : (int) $group) : $policy['pools'][$index]['versions'];
            $samples[] = ['category_id' => (int) $rule->category_id, 'difficulty' => $rule->difficulty, 'required' => (int) $rule->question_count, 'available' => count($ids), 'sample' => $ids === [] ? null : $pool->snapshot((int) $ids[0])];
        }

        return Inertia::render('Quiz/ExamPreview', ['exam' => $row, 'revision' => (int) $version->revision, 'samples' => $samples, 'history' => DB::table('exam_versions')->where('exam_id', $exam)->orderByDesc('revision')->get(['revision', 'state', 'published_at'])]);
    }

    public function home(Request $request, AccessControl $access, QuizEligibility $eligibility): Response
    {
        $employee = $this->employee($request);
        $ids = $access->employeeIds($this->actor($request), 'quiz.take');
        abort_unless($ids === null || in_array($employee, $ids, true), 403);
        $participants = $eligibility->forEmployee($employee);
        $exams = [];
        foreach ($participants as $p) {
            $versions = DB::table('exam_versions as v')->join('exams as e', 'e.id', '=', 'v.exam_id')->where('v.cycle_id', $p['cycle_id'])->where('v.state', 'published')->where('e.state', 'published')
                ->where(fn ($q) => $q->whereNotExists(fn ($g) => $g->selectRaw('1')->from('exam_version_groups as eg')->whereColumn('eg.exam_version_id', 'v.id'))->orWhereExists(fn ($g) => $g->selectRaw('1')->from('exam_version_groups as eg')->whereColumn('eg.exam_version_id', 'v.id')->where('eg.group_id', $p['group_id'])))
                ->get(['v.id', 'e.name', 'v.opens_at', 'v.closes_at', 'v.duration_seconds']);
            foreach ($versions as $v) {
                $exams[] = [...(array) $v, 'participant_id' => $p['id'], 'cycle_name' => $p['cycle_name'], 'eligibility_state' => $p['eligibility_state'], 'cycle_state' => $p['cycle_state']];
            }
        }
        $attempts = DB::table('exam_attempts')->where('origin', 'native')->whereIn('participant_id', array_column($participants, 'id'))->orderByDesc('id')->paginate(25, ['id', 'participant_id', 'attempt_no', 'state', 'deadline_at']);

        return Inertia::render('Quiz/Home', ['exams' => $exams, 'attempts' => $attempts]);
    }

    public function start(Request $request, AttemptService $service): RedirectResponse
    {
        $input = $request->validate(['participant_id' => ['required', 'integer', 'min:1'], 'exam_version_id' => ['required', 'integer', 'min:1']]);
        $id = $service->start($this->actor($request), $this->employee($request), (int) $input['participant_id'], (int) $input['exam_version_id']);

        return redirect('/quiz/attempts/'.$id);
    }

    public function show(Request $request, int $attempt, AttemptService $service): Response
    {
        return Inertia::render('Quiz/Attempt', $service->view($this->actor($request), $this->employee($request), $attempt));
    }

    public function image(Request $request, int $attempt, int $question, AttemptService $service, QuizImageStore $images): HttpResponse
    {
        return $images->response($service->imageFile($this->actor($request), $this->employee($request), $attempt, $question));
    }

    public function save(Request $request, int $attempt, AttemptService $service): JsonResponse
    {
        $input = $request->validate(['question_id' => ['required', 'integer', 'min:1'], 'option_id' => ['nullable', 'integer', 'min:1'], 'answer_version' => ['required', 'integer', 'min:1']]);

        return response()->json($service->save($this->actor($request), $this->employee($request), $attempt, $input));
    }

    public function submit(Request $request, int $attempt, AttemptService $service): RedirectResponse
    {
        $service->submit($this->actor($request), $this->employee($request), $attempt);

        return redirect('/quiz/attempts/'.$attempt);
    }

    public function retake(Request $request, int $attempt, AccessControl $access, AttemptService $service): RedirectResponse
    {
        $actor = $this->manage($request, $access);
        $input = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $service->retake($actor, $attempt, $input['reason']);

        return redirect('/quiz/exams')->with('status', 'Đã cấp quyền thi lại một lượt.');
    }

    public function release(Request $request, int $attempt, AccessControl $access, AttemptService $service): RedirectResponse
    {
        $service->release($this->manage($request, $access), $attempt);

        return redirect('/quiz/exams')->with('status', 'Đã phát hành kết quả.');
    }
}
