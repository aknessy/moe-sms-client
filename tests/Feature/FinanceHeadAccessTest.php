<?php

namespace Tests\Feature;

use App\Models\BasicInformation;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The head of Finance & Account works as a staff member first, with
 * Finance/Account added to the staff menu — and nothing else.
 */
class FinanceHeadAccessTest extends TestCase
{
    use RefreshDatabase;

    private function financeHead(): User
    {
        // The head sits in the department the role heads, which is what the
        // roster and the leave pages read their remit from.
        \App\Models\Department::updateOrCreate(
            ['department' => 'Department of Finance and Account'], ['role' => 'HOD Finance & Account']);

        return User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()
                ->create(['department' => 'Department of Finance and Account'])->ulid,
            'role' => 'HOD Finance & Account',
        ]);
    }

    private function labels(User $user): array
    {
        return array_column(Menu::forUser($user), 'label');
    }

    private function group(User $user, string $label): ?array
    {
        return collect(Menu::forUser($user))->firstWhere('label', $label);
    }

    public function test_they_have_every_staff_menu_group_and_finance_account(): void
    {
        // Everything the staff menu has, bar Accounts: Finance/Account replaces it.
        $staff = array_diff(array_column(Menu::selfService(), 'label'), ['Accounts']);
        $head = $this->labels($this->financeHead());

        foreach ($staff as $label) {
            $this->assertContains($label, $head);
        }
        $this->assertContains('Finance/Account', $head);
    }

    public function test_finance_account_carries_everything_under_it_and_banks(): void
    {
        $finance = $this->group($this->financeHead(), 'Finance/Account');
        $everything = array_column($this->group(User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create()->ulid, 'role' => 'Administrator',
        ]), 'Finance/Account')['children'], 'label');

        foreach ($everything as $item) {
            $this->assertContains($item, array_column($finance['children'], 'label'));
        }
        $this->assertContains('Staff Accounts', array_column($finance['children'], 'label'));
        $this->assertContains('Banks', array_column($finance['children'], 'label'));
    }

    public function test_there_is_no_accounts_menu_and_their_own_deductions_are_under_finance_account(): void
    {
        $head = $this->financeHead();

        $this->assertNull($this->group($head, 'Accounts'));

        // Pay Slip and their own deductions both live under Finance/Account.
        $finance = array_column($this->group($head, 'Finance/Account')['children'], 'label');
        $this->assertContains('Pay Slip', $finance);
        $this->assertContains('My Deductions', $finance);
        $this->assertSame(1, count(array_keys($finance, 'My Deductions')));

        // Both staff pages still open.
        $this->actingAs($head)->get(route('my-deductions'))->assertOk();
        $this->actingAs($head)->get(route('my-payslip'))->assertOk();
    }

    public function test_an_ordinary_staff_account_still_has_payslip_under_accounts(): void
    {
        $staff = User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create()->ulid, 'role' => 'User',
        ]);

        $this->assertContains('Payslip', array_column($this->group($staff, 'Accounts')['children'], 'label'));
        $this->assertNotContains('Finance/Account', $this->labels($staff));
    }

    public function test_they_reach_their_staff_pages_and_every_finance_page(): void
    {
        $head = $this->financeHead();

        foreach (['my-bio-data', 'my-leave', 'my-training', 'my-payslip', 'my-deductions', 'my-bank-account',
                  'my-record-amendment', 'my-retirement', 'hr-appraisal', 'change-password',
                  'salary-structure', 'allowances', 'staff-deductions', 'loans-advances', 'payroll',
                  'payslip', 'arrears-variations', 'remittances', 'staff-accounts', 'banks',
                  'hr-leave', 'leave-roster', 'gap-delegates'] as $route) {
            $this->actingAs($head)->get(route($route))->assertOk();
        }
    }

    public function test_they_are_kept_out_of_everything_else(): void
    {
        $head = $this->financeHead();

        foreach (['nominal-roll', 'bio-data', 'hr-promotions', 'config', 'users-roles', 'voter-registry',
                  'nominal-roll-report', 'record-amendments'] as $route) {
            $this->actingAs($head)->get(route($route))->assertForbidden();
        }
    }

    public function test_they_land_on_their_staff_dashboard(): void
    {
        $this->actingAs($this->financeHead())->get(route('dashboard'))->assertRedirect(route('my-bio-data'));
        $this->assertSame('my-bio-data', Menu::homeFor($this->financeHead()));
    }

    public function test_they_still_decide_staff_bank_requests(): void
    {
        $head = $this->financeHead();

        $this->assertTrue(Menu::mayKeepStaffAccounts($head));
        $this->actingAs($head)->get(route('staff-accounts'))->assertOk();
    }

    public function test_they_read_only_their_own_appraisal_and_make_their_own_declaration(): void
    {
        $head = $this->financeHead();

        $this->assertTrue(\App\Support\ReportingAuthority::mayDeclare($head, $head->staff));
        $this->assertFalse(\App\Support\ReportingAuthority::mayDeclare($head, BasicInformation::factory()->create()));
    }
}
