<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ParentMessage;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\AttendanceRecorder;
use App\Services\RiskAnalyzer;
use Database\Seeders\SchoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The third status "Permission" (ច្បាប់): away with the school's permission.
 * It lowers the attendance rate (a missed lesson), but it is never "unexplained",
 * it does not count as a day absent in a row, and parents get no absence alert.
 */
class PermissionStatusTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = SchoolSeeder::class;

    protected bool $seed = true;

    private User $admin;

    private SchoolClass $class;

    private Student $student;

    private TeachingAssignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-21 10:00:00'); // Saturday
        config(['services.telegram.token' => null]);
        $this->admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
        $this->class = SchoolClass::where('name', '10A')->firstOrFail();
        $this->student = $this->class->students()->orderBy('id')->firstOrFail();
        $this->assignment = $this->class->teachingAssignments()->firstOrFail();
    }

    private function past(string $date, string $status, int $period = 1, ?string $reason = null): void
    {
        $session = AttendanceSession::create([
            'school_class_id' => $this->class->id, 'subject_id' => $this->assignment->subject_id,
            'teacher_id' => $this->assignment->teacher_id, 'recorded_by' => $this->assignment->teacher_id,
            'date' => $date, 'period' => $period,
        ]);
        $session->records()->create(['student_id' => $this->student->id, 'status' => $status, 'absence_reason' => $reason]);
    }

    private function takeToday(string $status, ?string $reason = null): AttendanceSession
    {
        return app(AttendanceRecorder::class)->save($this->admin, [
            'school_class_id' => $this->class->id, 'subject_id' => $this->assignment->subject_id,
            'date' => today()->toDateString(), 'period' => 1,
            'statuses' => [$this->student->id => $status],
            'reasons' => $reason ? [$this->student->id => $reason] : [],
        ]);
    }

    public function test_a_student_can_be_marked_with_permission_and_keeps_the_reason(): void
    {
        $this->takeToday('permission', 'family_matter');

        $record = AttendanceRecord::where('student_id', $this->student->id)->sole();
        $this->assertSame('permission', $record->status);
        $this->assertSame('family_matter', $record->absence_reason);
    }

    public function test_permission_lowers_the_rate_but_is_not_absent_or_unexplained(): void
    {
        $this->past('2026-11-16', 'present');
        $this->past('2026-11-17', 'present');
        $this->past('2026-11-18', 'permission');
        $this->past('2026-11-19', 'permission');

        $risk = app(RiskAnalyzer::class)->forStudent($this->student->id);
        $this->assertSame(2, $risk->present);
        $this->assertSame(0, $risk->absent);
        $this->assertSame(2, $risk->permission);
        $this->assertEquals(50.0, $risk->rate);          // a missed lesson all the same
        $this->assertSame(0, $risk->unexplained);       // the school knows why
        $this->assertSame(0, $risk->daysInARow);        // not "absent in a row"
        $this->assertNull($risk->patternDay);           // and not an absence pattern
    }

    public function test_days_with_permission_send_no_alert_to_the_parents(): void
    {
        $this->past('2026-11-19', 'permission');
        $this->past('2026-11-20', 'permission');
        $this->takeToday('permission');

        $this->assertSame(0, ParentMessage::count());

        // A Permission day also ends a run of absences: absent, permission, absent = 1 day in a row
        $this->past('2026-11-18', 'absent');
        $this->takeToday('absent');
        $this->assertSame(1, app(RiskAnalyzer::class)->forStudent($this->student->id)->daysInARow);
        $this->assertSame(0, ParentMessage::count());
    }

    public function test_the_marking_page_done_page_and_history_show_permission(): void
    {
        $session = $this->takeToday('permission', 'sick');

        $this->actingAs($this->admin)->withSession(['locale' => 'en'])
            ->get(route('attendance.done', $session))->assertOk()->assertSee('Permission')->assertSee($this->student->name_latin);

        $this->actingAs($this->admin)->get('/attendance/history?status=permission')->assertOk()
            ->assertSee($this->student->name_latin);

        // The marking page of the same lesson: a Permission tab, and the saved Permission card
        $this->actingAs($this->admin)->get(route('attendance.mark', [
            'school_class_id' => $this->class->id, 'subject_id' => $this->assignment->subject_id,
            'date' => today()->toDateString(), 'period' => 1,
        ]))->assertOk()->assertSee('data-filter="permission"', false)
            ->assertSee('name="statuses['.$this->student->id.']" value="permission"', false);
    }

    public function test_a_record_can_be_changed_to_permission_from_history(): void
    {
        $this->past('2026-11-21', 'absent', reason: 'sick');
        $record = AttendanceRecord::where('student_id', $this->student->id)->sole();

        $this->actingAs($this->admin)->post(route('attendance.records.correct', $record), ['new_status' => 'permission'])
            ->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame('permission', $record->status);
        $this->assertSame('sick', $record->absence_reason);   // the reason stays
        $this->assertSame('permission', $record->corrections()->sole()->new_status);
    }

    public function test_the_app_api_accepts_permission(): void
    {
        $teacher = $this->assignment->teacher;
        $token = $teacher->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/attendance', [
            'school_class_id' => $this->class->id, 'subject_id' => $this->assignment->subject_id,
            'date' => today()->toDateString(), 'period' => 2,
            'records' => [['student_id' => $this->student->id, 'status' => 'permission', 'absence_reason' => 'sick']],
        ])->assertSuccessful()->assertJson(['permission' => 1, 'absent' => 0]);
    }
}
