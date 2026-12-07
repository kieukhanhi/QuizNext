<?php

namespace App\Modules\Evaluation\Application;

use App\Modules\Assessment\Contracts\AssessmentProgress;
use App\Modules\Identity\Contracts\AccessControl;
use App\Modules\Organization\Contracts\EmployeeDirectory;
use App\Modules\Performance\Contracts\PerformanceProgress;
use App\Modules\Quiz\Contracts\QuizProgress;
use App\Modules\Scoring\Contracts\ScoringProgress;
use App\Shared\Infrastructure\AuditWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class CycleService
{
    public const COMPONENTS = ['knowledge', 'attitude', 'performance'];

    public function __construct(private AccessControl $access, private EmployeeDirectory $directory, private AuditWriter $audit) {}

    private function manage(int $actor): void
    {
        abort_unless($this->access->global($actor, 'evaluation.manage'), 403);
    }

    private function cycle(int $id): stdClass
    {
        $row = DB::table('evaluation_cycles')->where('id', $id)->lockForUpdate()->first();
        abort_if($row === null, 404);

        return $row;
    }

    private function draft(stdClass $cycle): void
    {
        abort_unless($cycle->state === 'draft' && $cycle->locked_at === null, 409, 'Cycle is immutable.');
    }

    private function version(int $cycle): stdClass
    {
        $row = DB::table('cycle_versions')->where('cycle_id', $cycle)->orderByDesc('revision')->first();
        abort_if($row === null, 409);

        return $row;
    }

    private function timestamp(string $value): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, 'UTC')->format('Y-m-d H:i:s.u');
    }

    /** @return array{starts_at:string,ends_at:string,components:array<string,array{starts_at:string,ends_at:string}>} */
    private function config(array $input): array
    {
        $start = $this->timestamp($input['starts_at']);
        $end = $this->timestamp($input['ends_at']);
        if ($start >= $end) {
            throw ValidationException::withMessages(['ends_at' => 'Thời hạn phải sau thời điểm bắt đầu.']);
        }
        $components = [];
        foreach ($input['components'] as $key => $window) {
            $from = $this->timestamp($window['starts_at']);
            $to = $this->timestamp($window['ends_at']);
            if (! in_array($key, self::COMPONENTS, true) || $from < $start || $to > $end || $from >= $to) {
                throw ValidationException::withMessages(['components' => 'Thời hạn hạng mục phải nằm trong kỳ và có thời lượng dương.']);
            }
            $components[$key] = ['starts_at' => $from, 'ends_at' => $to];
        }

        return ['starts_at' => $start, 'ends_at' => $end, 'components' => $components];
    }

    private function insertVersion(int $cycle, int $revision, array $config): int
    {
        $now = now('UTC');

        return (int) DB::table('cycle_versions')->insertGetId(['cycle_id' => $cycle, 'revision' => $revision, 'config' => json_encode($config, JSON_THROW_ON_ERROR), 'state' => 'draft', 'published_at' => null, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function insertCycle(array $input, array $config): int
    {
        $now = now('UTC');
        $id = (int) DB::table('evaluation_cycles')->insertGetId(['code' => $input['code'], 'name' => $input['name'], 'state' => 'draft', 'starts_at' => $config['starts_at'], 'ends_at' => $config['ends_at'], 'locked_at' => null, 'created_at' => $now, 'updated_at' => $now]);
        $this->insertVersion($id, 1, $config);

        return $id;
    }

    public function create(int $actor, array $input): int
    {
        $this->manage($actor);
        $config = $this->config($input);

        return DB::transaction(function () use ($actor, $input, $config): int {
            $id = $this->insertCycle($input, $config);
            $this->audit->record($actor, 'evaluation.create', 'cycle', (string) $id);

            return $id;
        });
    }

    public function update(int $actor, int $id, array $input): void
    {
        $this->manage($actor);
        $config = $this->config($input);
        DB::transaction(function () use ($actor, $id, $input, $config): void {
            $cycle = $this->cycle($id);
            $this->draft($cycle);
            $old = $this->version($id);
            if ((int) $old->revision !== (int) $input['revision']) {
                throw ValidationException::withMessages(['revision' => 'Phiên bản đã thay đổi, hãy tải lại trang.']);
            }
            // Do not silently discard participant exemptions when removing components.
            foreach (DB::table('evaluation_participants')->where('cycle_id', $id)->pluck('scope_snapshot') as $raw) {
                $snapshot = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
                if (array_diff(array_keys($snapshot['component_exemptions'] ?? []), array_keys($config['components'])) !== []) {
                    throw ValidationException::withMessages(['components' => 'Hãy cập nhật miễn hạng mục của người tham gia trước khi bỏ hạng mục.']);
                }
            }
            $new = $this->insertVersion($id, (int) $old->revision + 1, $config);
            DB::table('cycle_versions')->where('id', $old->id)->update(['state' => 'retired', 'updated_at' => now('UTC')]);
            DB::table('evaluation_participants')->where('cycle_id', $id)->update(['cycle_version_id' => $new, 'updated_at' => now('UTC')]);
            DB::table('evaluation_cycles')->where('id', $id)->update(['code' => $input['code'], 'name' => $input['name'], 'starts_at' => $config['starts_at'], 'ends_at' => $config['ends_at'], 'updated_at' => now('UTC')]);
            $this->audit->record($actor, 'evaluation.revise', 'cycle', (string) $id);
        });
    }

    public function copy(int $actor, int $source, array $input): int
    {
        $this->manage($actor);

        return DB::transaction(function () use ($actor, $source, $input): int {
            $this->cycle($source);
            $config = json_decode((string) $this->version($source)->config, true, 512, JSON_THROW_ON_ERROR);
            $windows = [];
            foreach (array_keys($config['components']) as $key) {
                $windows[$key] = ['starts_at' => $input['starts_at'], 'ends_at' => $input['ends_at']];
            }
            $new = $this->insertCycle($input, $this->config([...$input, 'components' => $windows]));
            $this->audit->record($actor, 'evaluation.copy', 'cycle', (string) $new);

            return $new;
        });
    }

    /** @param list<int> $employees */
    public function enroll(int $actor, int $id, array $employees): void
    {
        $this->manage($actor);
        DB::transaction(function () use ($actor, $id, $employees): void {
            $this->draft($this->cycle($id));
            $version = $this->version($id);
            foreach ($employees as $employee) {
                $snapshot = $this->directory->evaluationSnapshot($employee);
                if ($snapshot === null) {
                    throw ValidationException::withMessages(['employee_ids' => 'Nhân viên không tồn tại.']);
                }
                if (DB::table('evaluation_participants')->where('cycle_id', $id)->where('employee_id', $employee)->exists()) {
                    throw ValidationException::withMessages(['employee_ids' => 'Nhân viên đã thuộc kỳ đánh giá.']);
                }
                $now = now('UTC');
                $participant = DB::table('evaluation_participants')->insertGetId(['cycle_id' => $id, 'cycle_version_id' => $version->id, 'employee_id' => $employee, 'group_id' => $snapshot['group_id'], 'scope_snapshot' => json_encode([...$snapshot, 'component_exemptions' => []], JSON_THROW_ON_ERROR), 'eligibility_state' => 'pending', 'eligibility_reason' => null, 'created_at' => $now, 'updated_at' => $now]);
                $this->audit->record($actor, 'evaluation.enroll', 'participant', (string) $participant);
            }
        });
    }

    public function eligibility(int $actor, int $id, int $participant, array $input): void
    {
        $this->manage($actor);
        DB::transaction(function () use ($actor, $id, $participant, $input): void {
            $this->draft($this->cycle($id));
            $row = DB::table('evaluation_participants')->where('cycle_id', $id)->where('id', $participant)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $snapshot = json_decode((string) $row->scope_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $current = $this->directory->evaluationSnapshot((int) $row->employee_id);
            $config = json_decode((string) $this->version($id)->config, true, 512, JSON_THROW_ON_ERROR);
            $exemptions = array_filter($input['component_exemptions'] ?? [], fn ($reason) => is_string($reason) && trim($reason) !== '');
            if (array_diff(array_keys($exemptions), array_keys($config['components'])) !== []) {
                throw ValidationException::withMessages(['component_exemptions' => 'Chỉ miễn hạng mục thuộc kỳ.']);
            }
            if ($input['eligibility_state'] === 'eligible' && ($current === null || ! in_array($current['employment_status'], ['active', 'leave'], true))) {
                throw ValidationException::withMessages(['eligibility_state' => 'Nhân viên không còn trong trạng thái làm việc/tạm nghỉ.']);
            }
            if ($input['eligibility_state'] !== 'eligible' && $exemptions !== []) {
                throw ValidationException::withMessages(['component_exemptions' => 'Miễn theo hạng mục chỉ áp dụng cho người đủ điều kiện.']);
            }
            $snapshot['component_exemptions'] = $exemptions;
            DB::table('evaluation_participants')->where('id', $participant)->update(['eligibility_state' => $input['eligibility_state'], 'eligibility_reason' => $input['eligibility_reason'] ?? null, 'scope_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'updated_at' => now('UTC')]);
            $this->audit->record($actor, 'evaluation.eligibility', 'participant', (string) $participant);
        });
    }

    public function remove(int $actor, int $id, int $participant): void
    {
        $this->manage($actor);
        DB::transaction(function () use ($actor, $id, $participant): void {
            $this->draft($this->cycle($id));
            $deleted = DB::table('evaluation_participants')->where('cycle_id', $id)->where('id', $participant)->delete();
            abort_unless($deleted === 1, 404);
            $this->audit->record($actor, 'evaluation.remove_draft_participant', 'participant', (string) $participant);
        });
    }

    public function transition(int $actor, int $id, string $target): void
    {
        $this->manage($actor);
        DB::transaction(function () use ($actor, $id, $target): void {
            $cycle = $this->cycle($id);
            $expected = ['draft' => 'scheduled', 'scheduled' => 'active', 'active' => 'reviewing', 'reviewing' => 'completed', 'completed' => 'archived'];
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            $missed = $cycle->state === 'scheduled' && $target === 'reviewing' && $now >= $cycle->ends_at;
            abort_unless(($expected[$cycle->state] ?? null) === $target || $missed, 409, 'Invalid lifecycle transition.');
            if ($target === 'scheduled') {
                $this->draft($cycle);
                if ($now >= $cycle->ends_at || ! DB::table('evaluation_participants')->where('cycle_id', $id)->where('eligibility_state', 'eligible')->exists() || DB::table('evaluation_participants')->where('cycle_id', $id)->whereIn('eligibility_state', ['pending', 'unknown'])->exists()) {
                    throw ValidationException::withMessages(['state' => 'Cần ít nhất một người đủ điều kiện, xử lý hết hồ sơ chờ và kỳ chưa hết hạn.']);
                }
                foreach (DB::table('evaluation_participants')->where('cycle_id', $id)->where('eligibility_state', 'eligible')->pluck('employee_id') as $employee) {
                    $snapshot = $this->directory->evaluationSnapshot((int) $employee);
                    if ($snapshot === null || ! in_array($snapshot['employment_status'], ['active', 'leave'], true)) {
                        throw ValidationException::withMessages(['state' => 'Có nhân viên không còn đủ điều kiện. Hãy rà soát danh sách.']);
                    }
                }
                $version = $this->version($id);
                DB::table('cycle_versions')->where('id', $version->id)->update(['state' => 'published', 'published_at' => $now, 'updated_at' => $now]);
            }
            if ($target === 'active' && ($now < $cycle->starts_at || $now >= $cycle->ends_at)) {
                throw ValidationException::withMessages(['state' => 'Chỉ mở kỳ trong thời hạn đã công bố.']);
            }
            if ($target === 'reviewing' && $now < $cycle->ends_at) {
                throw ValidationException::withMessages(['state' => 'Chỉ rà soát sau khi hết hạn kỳ.']);
            }
            $data = ['state' => $target, 'updated_at' => $now];
            if ($target === 'completed') {
                if (app(QuizProgress::class)->hasOpenAttempts($id)) {
                    throw ValidationException::withMessages(['state' => 'Còn lượt thi chưa chốt. Hãy xử lý hết hạn trước khi khóa kỳ.']);
                }
                if (app(AssessmentProgress::class)->hasPending($id) || app(PerformanceProgress::class)->hasPending($id)) {
                    throw ValidationException::withMessages(['state' => 'Còn đánh giá thái độ hoặc điểm kinh doanh chưa xử lý.']);
                }
                if (! app(ScoringProgress::class)->readyToLock($id)) {
                    throw ValidationException::withMessages(['state' => 'Mỗi người đủ điều kiện phải có kết quả tổng hợp đã công bố; không còn bản nháp/chờ duyệt.']);
                }
                $data['locked_at'] = $now;
            }
            DB::table('evaluation_cycles')->where('id', $id)->update($data);
            $this->audit->record($actor, 'evaluation.transition.'.$target, 'cycle', (string) $id);
        });
    }
}
