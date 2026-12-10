<?php

namespace Tests\Feature;

use App\Models\BasicInformation;
use App\Models\Department;
use App\Models\GapDelegate;
use App\Models\LeaveApplication;
use App\Models\PromotionBrief;
use App\Models\Bank;
use App\Models\BankAccountChange;
use App\Models\StaffBankAccount;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The head of Finance & Account answers for the Department of Finance and
 * Account: its leave applications, its staff's appraisals, and the officer
 * they designate to work alongside them.
 */
class FinanceDeskTest extends TestCase
{
    use RefreshDatabase;

    private const FINANCE = 'Department of Finance and Account';
    private const OTHER = 'Department of Electoral Operations';

    protected function setUp(): void
    {
        parent::setUp();

        Department::updateOrCreate(['department' => self::FINANCE], ['role' => 'HOD Finance & Account']);
        Department::updateOrCreate(['department' => self::OTHER], ['role' => 'HOD EOPs']);
    }

    private function account(string $role, string $department = self::FINANCE): User
    {
        return User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create(['department' => $department])->ulid,
            'role' => $role,
        ]);
    }

    private function financeHead(): User
    {
        return $this->account('HOD Finance & Account');
    }

    private function delegateOf(User $head): User
    {
        $officer = $this->account('User');

        $this->actingAs($head)->post(route('gap-delegates.store'), [
            'basic_information_ulid' => $officer->basic_information_ulid,
        ]);

        return $officer->fresh();
    }

    private function applyFor(User $officer, array $overrides = []): LeaveApplication
    {
        return LeaveApplication::create(array_merge([
            'basic_information_ulid' => $officer->basic_information_ulid,
            'leave_type' => 'Casual Leave',
            'effective_date' => now()->addMonth()->toDateString(),
            'days' => 5,
        ], $overrides));
    }

    private function onBrief(BasicInformation $staff): BasicInformation
    {
        PromotionBrief::create(['year' => now()->year, 'basic_information_ulid' => $staff->ulid, 'on_brief_at' => now()]);

        return $staff;
    }

    /* -------------------------------------------------------- the leave menu */

    public function test_leave_management_is_one_group_with_their_own_leave_their_departments_and_the_roster(): void
    {
        $menu = Menu::forUser($this->financeHead());

        $this->assertSame(1, count(array_filter($menu, fn ($g) => $g['label'] === 'Leave Management')));

        $leave = collect($menu)->firstWhere('label', 'Leave Management');
        $this->assertSame(['My Leave', 'Department Leave', 'Leave Roster'], array_column($leave['children'], 'label'));
    }

    /* --------------------------------------------- their department's leave */

    public function test_they_see_their_departments_applications_and_nobody_elses(): void
    {
        $head = $this->financeHead();
        $this->applyFor($this->account('User'));
        $this->applyFor($this->account('User', self::OTHER));

        $response = $this->actingAs($head)->get(route('hr-leave'))->assertOk();

        $applications = $response->viewData('applications');
        $this->assertSame(1, $applications->total());
        $this->assertSame(self::FINANCE, $applications->first()->staff->department);
        $this->assertSame(1, $response->viewData('total'));
        $this->assertSame(1, $response->viewData('counts')->sum());
    }

    public function test_the_administrator_still_sees_everyones(): void
    {
        $this->applyFor($this->account('User'));
        $this->applyFor($this->account('User', self::OTHER));

        $admin = $this->account('Administrator');

        $this->assertSame(2, $this->actingAs($admin)->get(route('hr-leave'))->viewData('total'));
    }

    public function test_they_read_their_departments_letters_but_not_other_departments(): void
    {
        $head = $this->financeHead();
        $mine = $this->applyFor($this->account('User'));
        $theirs = $this->applyFor($this->account('User', self::OTHER));

        $this->actingAs($head)->get(route('hr-leave.show', $mine->ulid))->assertOk();
        $this->actingAs($head)->get(route('hr-leave.show', $theirs->ulid))->assertForbidden();
    }

    public function test_they_record_leave_only_for_their_own_departments_staff(): void
    {
        $head = $this->financeHead();
        $inside = $this->account('User');
        $outside = $this->account('User', self::OTHER);

        $payload = fn ($officer) => [
            'basic_information_ulid' => $officer->basic_information_ulid, 'leave_type' => 'Casual Leave',
            'effective_date' => now()->addMonth()->toDateString(), 'days' => 5,
        ];

        $this->actingAs($head)->post(route('hr-leave.store'), $payload($inside))->assertSessionHasNoErrors();
        $this->actingAs($head)->post(route('hr-leave.store'), $payload($outside))->assertSessionHasErrors('basic_information_ulid');

        $this->assertSame(1, LeaveApplication::count());
    }

    public function test_the_picker_offers_only_their_departments_staff(): void
    {
        $head = $this->financeHead();
        $inside = $this->account('User');
        $this->account('User', self::OTHER);

        $options = $this->actingAs($head)->get(route('hr-leave'))->viewData('staffOptions');

        $this->assertTrue($options->has($inside->basic_information_ulid));
        $this->assertSame(
            [self::FINANCE],
            BasicInformation::whereIn('ulid', $options->keys())->pluck('department')->unique()->values()->all(),
        );
    }

    /* ---------------------------------------------- appraisals of their staff */

    public function test_they_open_their_staffs_reports_and_not_other_departments(): void
    {
        $head = $this->financeHead();
        $mine = $this->onBrief($this->account('User')->staff);
        $theirs = $this->onBrief($this->account('User', self::OTHER)->staff);
        $this->onBrief($head->staff);

        $response = $this->actingAs($head)->get(route('hr-appraisal', ['section' => 'general-remarks', 'staff' => $mine->ulid]))
            ->assertOk()->assertSee('one of your department');
        $this->assertSame($mine->ulid, $response->viewData('staff')->ulid);

        // Naming another department's officer opens nothing.
        $this->actingAs($head)->get(route('hr-appraisal', ['section' => 'general-remarks', 'staff' => $theirs->ulid]))
            ->assertOk();
        $this->assertNotSame($theirs->ulid, $this->actingAs($head)
            ->get(route('hr-appraisal', ['staff' => $theirs->ulid]))->viewData('staff')?->ulid);

        $picker = $this->actingAs($head)->get(route('hr-appraisal'))->viewData('staffOptions');
        $this->assertTrue($picker->has($mine->ulid));
        $this->assertFalse($picker->has($theirs->ulid));
    }

    public function test_they_appear_in_their_own_staff_dropdown_when_on_the_promotion_brief(): void
    {
        $head = $this->financeHead();

        // Not on this year's brief: no report is open on them, as for anyone.
        $this->assertFalse($this->actingAs($head)->get(route('hr-appraisal'))
            ->viewData('staffOptions')->has($head->basic_information_ulid));

        $this->onBrief($head->staff);

        $this->assertTrue($this->actingAs($head)->get(route('hr-appraisal'))
            ->viewData('staffOptions')->has($head->basic_information_ulid));
    }

    public function test_with_no_one_named_it_opens_on_their_own_report(): void
    {
        $head = $this->financeHead();
        $this->onBrief($head->staff);

        $this->actingAs($head)->get(route('hr-appraisal'))->assertOk()
            ->assertViewHas('staff', fn ($staff) => $staff->ulid === $head->basic_information_ulid)
            ->assertSee('Appraisal for');
    }

    public function test_they_act_on_the_reporting_officers_sections_for_their_staff(): void
    {
        $head = $this->financeHead();
        $staff = $this->onBrief($this->account('User')->staff);

        $this->actingAs($head)->post(route('hr-appraisal.general-remarks'), [
            'staff' => $staff->ulid, 'section' => 'general-remarks', 'remarks' => 'Reliable and thorough.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($head)->post(route('hr-appraisal.reporting-officer-declaration'), [
            'staff' => $staff->ulid, 'section' => 'reporting-officer-declaration',
            'officer_name' => 'Agbor Patience', 'post_held' => 'Chief Accountant', 'grade_level' => '14',
            'declared_on' => '2026-12-10', 'signature' => 'A. Patience',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($head)->post(route('hr-appraisal.suggestions'), [
            'staff' => $staff->ulid, 'section' => 'suggestions', 'different_job_suggested' => 'no',
            'acted_on' => '2026-12-10', 'signature' => 'A. Patience',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('general_remarks', ['basic_information_ulid' => $staff->ulid]);
        $this->assertDatabaseHas('reporting_officer_declarations', ['basic_information_ulid' => $staff->ulid]);
        $this->assertDatabaseHas('suggestions', ['basic_information_ulid' => $staff->ulid]);
    }

    public function test_the_sections_that_are_the_officers_own_stay_theirs(): void
    {
        $head = $this->financeHead();
        $staff = $this->onBrief($this->account('User')->staff);

        // The officer's own bio-data, commendation and declaration are not the head's to write.
        $this->actingAs($head)->post(route('hr-appraisal.commendations'), [
            'staff' => $staff->ulid, 'section' => 'commendations', 'commended' => 'no',
        ])->assertForbidden();

        $this->actingAs($head)->post(route('hr-appraisal.staff-declaration'), [
            'staff' => $staff->ulid, 'section' => 'staff-declaration', 'comments' => 'x',
            'declared_on' => '2026-12-10', 'signature' => 'x',
        ])->assertForbidden();

        $this->actingAs($head)->post(route('hr-appraisal.counter-signing-officer-report'), [
            'staff' => $staff->ulid, 'section' => 'counter-signing-officer-report',
        ])->assertForbidden();
    }

    public function test_they_cannot_act_on_another_departments_report(): void
    {
        $head = $this->financeHead();
        $outsider = $this->onBrief($this->account('User', self::OTHER)->staff);

        $this->actingAs($head)->post(route('hr-appraisal.general-remarks'), [
            'staff' => $outsider->ulid, 'section' => 'general-remarks', 'remarks' => 'No.',
        ])->assertForbidden();

        $this->assertDatabaseMissing('general_remarks', ['basic_information_ulid' => $outsider->ulid]);
    }

    public function test_they_still_make_their_own_declaration_as_a_staff_member(): void
    {
        $head = $this->financeHead();
        $this->onBrief($head->staff);

        $this->actingAs($head)->post(route('hr-appraisal.staff-declaration'), [
            'staff' => $head->basic_information_ulid, 'section' => 'staff-declaration',
            'comments' => 'None.', 'declared_on' => '2026-12-10', 'signature' => 'Me',
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_a_delegate_reads_the_departments_reports_but_acts_on_none(): void
    {
        $head = $this->financeHead();
        $delegate = $this->delegateOf($head);
        $staff = $this->onBrief($this->account('User')->staff);

        $this->actingAs($delegate)->get(route('hr-appraisal', ['section' => 'general-remarks', 'staff' => $staff->ulid]))
            ->assertOk()->assertSee('HOD Finance &amp; Account', false);

        foreach ([
            ['hr-appraisal.general-remarks', ['remarks' => 'x']],
            ['hr-appraisal.suggestions', ['different_job_suggested' => 'no', 'acted_on' => '2026-12-10', 'signature' => 'x']],
            ['hr-appraisal.reporting-officer-declaration', ['officer_name' => 'x', 'post_held' => 'x', 'grade_level' => '1', 'declared_on' => '2026-12-10', 'signature' => 'x']],
        ] as [$route, $body]) {
            $this->actingAs($delegate)->post(route($route), $body + ['staff' => $staff->ulid])->assertForbidden();
        }
    }

    /* -------------------------------------------------------------- delegates */

    public function test_the_head_designates_an_officer_of_their_department(): void
    {
        $head = $this->financeHead();
        $officer = $this->account('User');

        $this->actingAs($head)->get(route('gap-delegates'))->assertOk()->assertSee('Delegate an Officer')->assertDontSee('Registry Officer');
        $this->actingAs($head)->post(route('gap-delegates.store'), ['basic_information_ulid' => $officer->basic_information_ulid])
            ->assertRedirect(route('gap-delegates'));

        $this->assertSame('Registry Officer', $officer->fresh()->role);
        $this->assertSame(1, \App\Models\Notification::where('user_id', $officer->id)
            ->where('body', 'like', '%HOD Finance & Account%')->count());
    }

    public function test_the_finance_head_sees_plain_delegation_wording_and_hod_gap_keeps_the_registry_wording(): void
    {
        $finance = $this->financeHead();
        $labels = array_column(Menu::forUser($finance), 'label');
        $this->assertContains('Delegates', $labels);
        $this->assertNotContains('Registry Officer Delegates', $labels);

        $this->actingAs($finance)->get(route('gap-delegates'))
            ->assertSee('Delegated Officers')->assertDontSee('Registry Officer');

        $gap = $this->account('HOD GAP', 'Department of General Administration and Procurement');
        $this->assertContains('Registry Officer Delegates', array_column(Menu::forUser($gap), 'label'));
        $this->actingAs($gap)->get(route('gap-delegates'))->assertSee('Designate a Registry Officer');
    }

    public function test_the_staff_dropdown_shows_an_icon_and_text_when_there_is_nobody_to_pick(): void
    {
        $finance = $this->financeHead();

        // Nobody else in the department yet.
        $html = $this->actingAs($finance)->get(route('gap-delegates'))->assertOk()->getContent();

        $this->assertStringContainsString('data-picker-none', $html);
        $this->assertStringContainsString('No staff available', $html);
        $this->assertStringNotContainsString('No staff match that search.', $html);

        // With somebody to pick, the usual "no match" line stands instead.
        $this->account('User');
        $html = $this->actingAs($finance)->get(route('gap-delegates'))->getContent();

        $this->assertStringNotContainsString('data-picker-none', $html);
        $this->assertStringContainsString('No staff match that search.', $html);
    }

    public function test_an_officer_of_another_department_cannot_be_designated(): void
    {
        $head = $this->financeHead();
        $outsider = $this->account('User', self::OTHER);

        $this->actingAs($head)->post(route('gap-delegates.store'), ['basic_information_ulid' => $outsider->basic_information_ulid])
            ->assertSessionHasErrors('basic_information_ulid');

        $this->assertSame('User', $outsider->fresh()->role);
    }

    public function test_each_head_sees_and_withdraws_only_their_own_delegates(): void
    {
        $finance = $this->financeHead();
        $gap = $this->account('HOD GAP', 'Department of General Administration and Procurement');

        $mine = $this->delegateOf($finance);
        $gapOfficer = $this->account('User', 'Department of General Administration and Procurement');
        $this->actingAs($gap)->post(route('gap-delegates.store'), ['basic_information_ulid' => $gapOfficer->basic_information_ulid]);

        $financeSees = $this->actingAs($finance)->get(route('gap-delegates'))->viewData('delegates');
        $this->assertSame([$mine->basic_information_ulid], $financeSees->pluck('basic_information_ulid')->all());

        $gapSees = $this->actingAs($gap)->get(route('gap-delegates'))->viewData('delegates');
        $this->assertSame([$gapOfficer->basic_information_ulid], $gapSees->pluck('basic_information_ulid')->all());

        // Neither can withdraw the other's.
        $this->actingAs($finance)->post(route('gap-delegates.revoke', $gapOfficer->basic_information_ulid))->assertNotFound();
        $this->actingAs($gap)->post(route('gap-delegates.revoke', $mine->basic_information_ulid))->assertNotFound();

        $this->actingAs($finance)->post(route('gap-delegates.revoke', $mine->basic_information_ulid))->assertRedirect();
        $this->assertSame('User', $mine->fresh()->role);
    }

    public function test_a_delegate_has_the_heads_menu_but_cannot_designate(): void
    {
        $delegate = $this->delegateOf($this->financeHead());
        $labels = array_column(Menu::forUser($delegate), 'label');

        $this->assertContains('Finance/Account', $labels);
        $this->assertContains('Leave Management', $labels);
        $this->assertNotContains('Delegates', $labels);
        $this->assertNotContains('Registry', $labels);

        $this->actingAs($delegate)->get(route('gap-delegates'))->assertForbidden();
    }

    public function test_a_delegate_works_the_department_leave_but_only_the_departments(): void
    {
        $delegate = $this->delegateOf($this->financeHead());
        $this->applyFor($this->account('User'));
        $this->applyFor($this->account('User', self::OTHER));

        $this->assertSame(1, $this->actingAs($delegate)->get(route('hr-leave'))->assertOk()->viewData('total'));
    }

    public function test_a_delegate_is_kept_out_of_the_rest_of_the_system(): void
    {
        $delegate = $this->delegateOf($this->financeHead());

        foreach (['nominal-roll', 'config', 'users-roles', 'voter-registry'] as $route) {
            $this->actingAs($delegate)->get(route($route))->assertForbidden();
        }
    }

    public function test_a_delegate_works_in_staff_accounts_but_cannot_decide_a_staff_request(): void
    {
        $head = $this->financeHead();
        $delegate = $this->delegateOf($head);

        $asker = User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create(['department' => self::FINANCE])->ulid,
            'role' => 'User',
        ]);
        $zenith = Bank::create(['name' => 'Zenith Bank', 'sort_code' => '057']);
        $this->actingAs($asker)->post(route('my-bank-account.store'), ['bank_id' => $zenith->id, 'account_number' => '9876543210']);
        $change = BankAccountChange::sole();

        $this->actingAs($delegate)->get(route('staff-accounts'))->assertOk()->assertDontSee('name="decision"', false);
        $this->actingAs($delegate)->post(route('staff-accounts.review', $change->id), ['decision' => 'approved'])->assertForbidden();

        // The head can.
        $this->actingAs($head)->post(route('staff-accounts.review', $change->id), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $change->fresh()->status);
    }

    public function test_a_delegate_builds_the_departments_leave_roster(): void
    {
        $delegate = $this->delegateOf($this->financeHead());

        $this->actingAs($delegate)->get(route('leave-roster'))->assertOk();
    }
}
