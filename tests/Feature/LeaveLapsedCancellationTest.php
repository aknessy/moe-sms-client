<?php

namespace Tests\Feature;

use App\Models\BasicInformation;
use App\Models\LeaveApplication;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A leave application nobody decided before the day the officer was to
 * proceed is cancelled, and the officer is told to apply again.
 */
class LeaveLapsedCancellationTest extends TestCase
{
    use RefreshDatabase;

    private function officer(): User
    {
        return User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create()->ulid,
            'role' => 'User',
        ]);
    }

    private function apply(User $officer, string $date, string $status = 'pending'): LeaveApplication
    {
        return LeaveApplication::create([
            'basic_information_ulid' => $officer->basic_information_ulid,
            'leave_type' => 'Casual Leave', 'effective_date' => $date, 'days' => 5, 'status' => $status,
        ]);
    }

    public function test_a_pending_application_past_its_start_date_is_cancelled_and_the_officer_told(): void
    {
        $officer = $this->officer();
        $lapsed = $this->apply($officer, now()->subDay()->toDateString());

        $this->assertSame(1, LeaveApplication::cancelLapsed());

        $this->assertSame('cancelled', $lapsed->fresh()->status);

        $notice = Notification::where('user_id', $officer->id)->where('title', 'like', '%cancelled%')->sole();
        $this->assertStringContainsString('apply again', $notice->body);
        $this->assertSame(route('my-leave'), $notice->url);
    }

    public function test_one_starting_today_or_later_is_left_alone(): void
    {
        $officer = $this->officer();
        $today = $this->apply($officer, now()->toDateString());
        $later = $this->apply($officer, now()->addDays(3)->toDateString());

        $this->assertSame(0, LeaveApplication::cancelLapsed());
        $this->assertSame('pending', $today->fresh()->status);
        $this->assertSame('pending', $later->fresh()->status);
    }

    public function test_decided_applications_are_never_cancelled(): void
    {
        $officer = $this->officer();
        $approved = $this->apply($officer, now()->subWeek()->toDateString(), 'approved');
        $declined = $this->apply($officer, now()->subWeek()->toDateString(), 'declined');

        $this->assertSame(0, LeaveApplication::cancelLapsed());
        $this->assertSame('approved', $approved->fresh()->status);
        $this->assertSame('declined', $declined->fresh()->status);
    }

    public function test_running_it_twice_notifies_once(): void
    {
        $officer = $this->officer();
        $this->apply($officer, now()->subDay()->toDateString());

        LeaveApplication::cancelLapsed();
        LeaveApplication::cancelLapsed();

        $this->assertSame(1, Notification::where('user_id', $officer->id)->where('title', 'like', '%cancelled%')->count());
    }

    public function test_the_command_does_it(): void
    {
        $this->apply($this->officer(), now()->subDay()->toDateString());

        $this->artisan('leave:cancel-lapsed')->expectsOutput('1 lapsed leave application(s) cancelled.')->assertExitCode(0);
    }

    public function test_opening_the_leave_page_cancels_it_without_waiting_for_the_schedule(): void
    {
        $officer = $this->officer();
        $lapsed = $this->apply($officer, now()->subDay()->toDateString());

        $this->actingAs($officer)->get(route('my-leave'))->assertOk()->assertSee('Cancelled');

        $this->assertSame('cancelled', $lapsed->fresh()->status);
    }

    public function test_the_officer_can_apply_again(): void
    {
        $officer = $this->officer();
        $this->apply($officer, now()->subDay()->toDateString());
        LeaveApplication::cancelLapsed();

        $this->actingAs($officer)->post(route('my-leave.store'), [
            'leave_type' => 'Casual Leave', 'effective_date' => now()->addDays(10)->toDateString(), 'days' => 5,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, LeaveApplication::where('status', 'pending')->count());
    }
}
