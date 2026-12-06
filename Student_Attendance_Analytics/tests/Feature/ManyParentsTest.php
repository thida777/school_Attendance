<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Intervention;
use App\Models\ParentMessage;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\ParentReplies;
use Database\Seeders\SchoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A student with a father and a mother: both are shown, both get messages, only one answer counts. */
class ManyParentsTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = SchoolSeeder::class;

    protected bool $seed = true;

    private User $admin;

    private Student $student;

    private Guardian $father;

    private Guardian $mother;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
        $this->student = SchoolClass::where('name', '10A')->firstOrFail()->students()->orderBy('id')->firstOrFail();
        $this->father = $this->student->guardians()->firstOrFail();
        $this->student->guardians()->updateExistingPivot($this->father->id, ['relation' => 'father']);
        $this->father->update(['telegram_chat_id' => '700001']);
        $this->mother = Guardian::create(['name' => 'Sok Dara', 'name_km' => 'សុខ ដារា', 'phone' => '099888777', 'telegram_chat_id' => '700002']);
        $this->mother->students()->attach($this->student->id, ['relation' => 'mother']);
    }

    public function test_student_page_lists_every_parent_with_an_add_button(): void
    {
        $this->actingAs($this->admin)->get(route('students.show', $this->student))
            ->assertOk()
            ->assertSee($this->father->name)
            ->assertSee('Sok Dara')
            ->assertSee(route('parents.index', ['add_for' => $this->student->id]), false);
    }

    public function test_a_written_message_goes_to_each_parent_with_their_own_name(): void
    {
        $this->actingAs($this->admin)->post(route('messages.store', $this->student), ['body' => 'Please come to the meeting.'])
            ->assertRedirect();

        $messages = ParentMessage::where('student_id', $this->student->id)->where('type', 'manual')->get();
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('Hello Sok Dara', $messages->firstWhere('guardian_id', $this->mother->id)->body);
        $this->assertStringContainsString("Hello {$this->father->name}", $messages->firstWhere('guardian_id', $this->father->id)->body);
        $this->assertStringNotContainsString('Sok Dara', $messages->firstWhere('guardian_id', $this->father->id)->body);
    }

    public function test_a_phone_that_exists_offers_to_add_the_child_to_that_parent(): void
    {
        $other = Student::whereKeyNot($this->student->id)->orderBy('id')->firstOrFail();

        $this->actingAs($this->admin)->post(route('parents.store'), [
            'name' => 'Sok Dara again', 'phone' => '099 888 777', 'relation' => 'mother', 'student_ids' => [$other->id],
        ])->assertSessionHasErrors('phone')->assertSessionHas('existing_parent', $this->mother->id);
        $this->assertSame(1, Guardian::where('phone', '099888777')->count());

        $this->actingAs($this->admin)->post(route('parents.link', $this->mother), [
            'student_ids' => [$other->id], 'relation' => 'mother',
        ])->assertRedirect();
        $this->assertEqualsCanonicalizing([$this->student->id, $other->id], $this->mother->students()->pluck('students.id')->all());
    }

    public function test_when_one_parent_answered_the_other_parent_sees_it_and_nothing_is_doubled(): void
    {
        $toFather = $this->alertTo($this->father);
        $toMother = $this->alertTo($this->mother);
        $replies = app(ParentReplies::class);

        $first = $replies->answer("reply:{$toFather->id}:call_me", '700001');
        $this->assertTrue($first['done']);

        $second = $replies->answer("reply:{$toMother->id}:sick", '700002');
        $this->assertTrue($second['done']);
        $this->assertNull($second['thanks']);
        $this->assertStringContainsString('Already answered by the father', $second['popup']);
        $this->assertNull($toMother->fresh()->reply);
        $this->assertSame(1, Intervention::where('student_id', $this->student->id)->where('action', 'phone_call')->count());
    }

    public function test_editing_a_student_keeps_every_parent(): void
    {
        $this->actingAs($this->admin)->put(route('students.update', $this->student), [
            'name_km' => $this->student->name_km, 'name_latin' => 'New Name', 'student_code' => $this->student->student_code,
            'gender' => $this->student->gender, 'school_class_id' => $this->student->school_class_id, 'status' => 'active',
            // an old form could still send a parent: it is ignored on Edit
            'guardian_name' => 'Someone Else', 'guardian_phone' => '012345999', 'guardian_relation' => 'guardian',
        ])->assertSessionHasNoErrors();

        $this->assertSame('New Name', $this->student->fresh()->name_latin);
        $this->assertEqualsCanonicalizing([$this->father->id, $this->mother->id], $this->student->guardians()->pluck('guardians.id')->all());
        $this->assertFalse(Guardian::where('phone', '012345999')->exists());

        $values = $this->student->fresh()->formValues();
        $this->assertCount(2, $values['_parents']);
        $this->assertArrayNotHasKey('guardian_phone', $values);
    }

    private function alertTo(Guardian $guardian): ParentMessage
    {
        return ParentMessage::create([
            'guardian_id' => $guardian->id, 'student_id' => $this->student->id, 'type' => 'absence_alert',
            'channel' => 'telegram', 'body' => 'alert', 'status' => 'sent', 'sent_at' => now(),
        ]);
    }
}
