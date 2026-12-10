<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAccountChange;
use App\Models\BasicInformation;
use App\Models\StaffBankAccount;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Finance/Account's Staff Accounts: the bank an officer's pay goes into and
 * their account number. The banks and their sort codes are kept in Settings.
 */
class StaffAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role = 'Administrator'): User
    {
        return User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create()->ulid,
            'role' => $role,
        ]);
    }

    private function bank(string $name = 'First Bank of Nigeria', string $sortCode = '011151003'): Bank
    {
        return Bank::create(['name' => $name, 'sort_code' => $sortCode]);
    }

    private function save(User $viewer, BasicInformation $staff, ?Bank $bank = null, array $overrides = [])
    {
        return $this->actingAs($viewer)->post(route('staff-accounts.store'), array_merge([
            'basic_information_ulid' => $staff->ulid,
            'bank_id' => ($bank ?? $this->bank())->id,
            'account_number' => '0123456789',
        ], $overrides));
    }

    /* ------------------------------------------------------ the banks in Settings */

    public function test_settings_lists_the_banks_and_adds_one(): void
    {
        $admin = $this->actor();

        $this->actingAs($admin)->get(route('banks'))->assertOk()->assertSee('No banks added yet');

        $this->actingAs($admin)->post(route('banks.store'), ['name' => 'Zenith Bank', 'sort_code' => '057150013'])
            ->assertRedirect(route('banks'));

        $this->assertDatabaseHas('banks', ['name' => 'Zenith Bank', 'sort_code' => '057150013']);
        $this->actingAs($admin)->get(route('banks'))->assertSee('Zenith Bank')->assertSee('057150013');
    }

    public function test_a_bank_is_validated(): void
    {
        $admin = $this->actor();
        $this->bank('Access Bank', '044150149');

        $this->actingAs($admin)->post(route('banks.store'), ['name' => '', 'sort_code' => '044'])
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('banks.store'), ['name' => 'Access Bank', 'sort_code' => '044'])
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('banks.store'), ['name' => 'X Bank', 'sort_code' => 'abc'])
            ->assertSessionHasErrors('sort_code');
        $this->actingAs($admin)->post(route('banks.store'), ['name' => 'X Bank', 'sort_code' => '1'])
            ->assertSessionHasErrors('sort_code');

        $this->assertSame(1, Bank::count());
    }

    public function test_a_bank_can_be_corrected_and_the_correction_reaches_its_accounts(): void
    {
        $admin = $this->actor();
        $bank = $this->bank('Zenith Bnak', '057');
        $this->save($admin, BasicInformation::factory()->create(), $bank);

        $this->actingAs($admin)->post(route('banks.update', $bank->id), [
            'name' => 'Zenith Bank', 'sort_code' => '057150013',
        ])->assertRedirect(route('banks'));

        $this->actingAs($admin)->get(route('staff-accounts'))
            ->assertSee('Zenith Bank')->assertSee('057150013')->assertDontSee('Zenith Bnak');
    }

    public function test_a_bank_with_no_accounts_can_be_removed_but_one_in_use_cannot(): void
    {
        $admin = $this->actor();
        $unused = $this->bank('Unused Bank', '111');
        $used = $this->bank('Used Bank', '222');
        $this->save($admin, BasicInformation::factory()->create(), $used);

        $this->actingAs($admin)->post(route('banks.remove', $unused->id))->assertRedirect(route('banks'));
        $this->assertDatabaseMissing('banks', ['id' => $unused->id]);

        $this->actingAs($admin)->post(route('banks.remove', $used->id))->assertSessionHasErrors('bank');
        $this->assertDatabaseHas('banks', ['id' => $used->id]);
    }

    public function test_the_banks_have_their_own_page_under_administration_and_not_in_settings(): void
    {
        $admin = $this->actor();

        $administration = collect(Menu::forUser($admin))->firstWhere('label', 'Administration');
        $this->assertContains('Banks', array_column($administration['children'], 'label'));

        $this->actingAs($admin)->get(route('banks'))->assertOk()->assertSee('Add Bank');
        $this->actingAs($admin)->get(route('config'))->assertOk()->assertDontSee('Add Bank');
    }

    public function test_the_head_of_finance_and_account_keeps_the_banks_too(): void
    {
        $head = $this->actor('HOD Finance & Account');

        // Under Finance/Account for them, with the rest of what they run.
        $finance = collect(Menu::forUser($head))->firstWhere('label', 'Finance/Account');
        $this->assertContains('Banks', array_column($finance['children'], 'label'));

        $this->actingAs($head)->get(route('banks'))->assertOk();
        $this->actingAs($head)->post(route('banks.store'), ['name' => 'Zenith Bank', 'sort_code' => '057'])
            ->assertRedirect(route('banks'));
        $this->assertSame(1, Bank::count());

        // The rest of Settings stays the Administrator's.
        $this->actingAs($head)->get(route('config'))->assertForbidden();
    }

    public function test_nobody_else_is_offered_or_admitted_to_the_banks(): void
    {
        $bank = $this->bank();

        foreach (['HOD GAP', 'Registry Officer', 'HOD ICT', 'Commissioner', 'User'] as $role) {
            $viewer = $this->actor($role);

            $labels = collect(Menu::forUser($viewer))
                ->flatMap(fn ($g) => array_column($g['children'] ?? [], 'label'))->all();
            $this->assertNotContains('Banks', $labels, $role);

            $this->actingAs($viewer)->get(route('banks'))->assertForbidden();
            $this->actingAs($viewer)->post(route('banks.store'), ['name' => 'Sneaky', 'sort_code' => '123'])->assertForbidden();
            $this->actingAs($viewer)->post(route('banks.update', $bank->id), ['name' => 'X', 'sort_code' => '123'])->assertForbidden();
            $this->actingAs($viewer)->post(route('banks.remove', $bank->id))->assertForbidden();
        }

        $this->assertSame(['First Bank of Nigeria'], Bank::pluck('name')->all());
    }

    /* ------------------------------------------------------------- the page */

    public function test_it_is_on_the_finance_account_menu(): void
    {
        $finance = collect(Menu::forUser($this->actor()))->firstWhere('label', 'Finance/Account');

        $this->assertContains('Staff Accounts', array_column($finance['children'], 'label'));
    }

    public function test_with_no_banks_set_up_the_form_says_where_to_add_them(): void
    {
        $this->actingAs($this->actor())->get(route('staff-accounts'))
            ->assertOk()
            ->assertSee('No banks have been set up yet')
            ->assertSee('Administration > Banks')
            ->assertDontSee('name="bank_id"', false)
            ->assertSee('No staff accounts recorded yet.');
    }

    public function test_the_form_offers_exactly_the_banks_from_settings_with_their_sort_codes(): void
    {
        $this->bank('Zenith Bank', '057150013');
        $this->bank('Access Bank', '044150149');

        $response = $this->actingAs($this->actor())->get(route('staff-accounts'))
            ->assertOk()
            ->assertSee('name="bank_id"', false)
            ->assertSee('name="account_number"', false)
            ->assertSee('Zenith Bank')->assertSee('Access Bank')
            // The sort code comes with the bank rather than being typed.
            ->assertDontSee('name="sort_code"', false);

        $this->assertSame(
            ['Access Bank' => '044150149', 'Zenith Bank' => '057150013'],
            $response->viewData('banks')->pluck('sort_code', 'name')->all(),
        );
    }

    public function test_an_account_is_recorded_and_listed_with_the_banks_sort_code(): void
    {
        $staff = BasicInformation::factory()->create(['surname' => 'Banked']);

        $this->save($this->actor(), $staff)->assertRedirect(route('staff-accounts'));

        $this->assertDatabaseHas('staff_bank_accounts', [
            'basic_information_ulid' => $staff->ulid, 'account_number' => '0123456789',
        ]);

        $this->actingAs($this->actor())->get(route('staff-accounts'))
            ->assertSee('Banked')->assertSee('First Bank of Nigeria')
            ->assertSee('011151003')->assertSee('0123456789');
    }

    public function test_the_fields_are_validated(): void
    {
        $staff = BasicInformation::factory()->create();
        $admin = $this->actor();
        $bank = $this->bank();

        $this->save($admin, $staff, $bank, ['basic_information_ulid' => ''])
            ->assertSessionHasErrors(['basic_information_ulid' => 'Pick a staff.']);
        $this->save($admin, $staff, $bank, ['bank_id' => ''])->assertSessionHasErrors('bank_id');
        $this->save($admin, $staff, $bank, ['bank_id' => 9999])->assertSessionHasErrors('bank_id');
        $this->save($admin, $staff, $bank, ['account_number' => '12345'])->assertSessionHasErrors('account_number');
        $this->save($admin, $staff, $bank, ['account_number' => 'abcdefghij'])->assertSessionHasErrors('account_number');

        $this->assertSame(0, StaffBankAccount::count());
    }

    public function test_the_table_can_be_searched(): void
    {
        $admin = $this->actor();
        $this->save($admin, BasicInformation::factory()->create(['surname' => 'Findable']), $this->bank('Zenith Bank', '057'));
        $this->save($admin, BasicInformation::factory()->create(['surname' => 'Elsewhere']), $this->bank('GTBank', '058'));

        $response = $this->actingAs($admin)->get(route('staff-accounts', ['q' => 'Zenith']))->assertOk();

        $this->assertSame(['Findable'], $response->viewData('accounts')->getCollection()->pluck('staff.surname')->all());
    }

    /* ------------------- the Administrator and Finance's head change banks directly */

    private function moveTo(User $viewer, StaffBankAccount $account, ?Bank $bank, array $overrides = [])
    {
        return $this->actingAs($viewer)->post(route('staff-accounts.transfer', $account->id), array_merge([
            'bank_id' => $bank?->id, 'account_number' => '9876543210',
        ], $overrides));
    }

    /** An account at the first bank, and a second bank to move to. */
    private function accountAndAnotherBank(): array
    {
        $this->save($this->actor(), BasicInformation::factory()->create(['surname' => 'Moving']));

        return [StaffBankAccount::sole(), $this->bank('Zenith Bank', '057150013')];
    }

    public function test_the_administrator_moves_an_officer_at_once_with_no_approval(): void
    {
        [$account, $zenith] = $this->accountAndAnotherBank();

        $this->moveTo($this->actor(), $account, $zenith)->assertRedirect()->assertSessionHas('status');

        $this->assertSame($zenith->id, $account->fresh()->bank_id);
        $this->assertSame('9876543210', $account->fresh()->account_number);
        $this->assertSame(0, BankAccountChange::count());
    }

    public function test_the_head_of_finance_and_account_moves_them_at_once_too(): void
    {
        [$account, $zenith] = $this->accountAndAnotherBank();

        $this->moveTo($this->actor('HOD Finance & Account'), $account, $zenith)->assertSessionHasNoErrors();

        $this->assertSame($zenith->id, $account->fresh()->bank_id);
    }

    public function test_the_officer_is_told_when_their_bank_is_changed_for_them(): void
    {
        $staff = BasicInformation::factory()->create();
        $officer = User::factory()->create(['basic_information_ulid' => $staff->ulid, 'role' => 'User']);
        $this->save($this->actor(), $staff);
        $zenith = $this->bank('Zenith Bank', '057');

        $this->moveTo($this->actor(), StaffBankAccount::sole(), $zenith);

        $this->assertSame(1, \App\Models\Notification::where('user_id', $officer->id)
            ->where('title', 'like', '%changed%')->count());
    }

    public function test_recording_an_officers_account_again_corrects_it_directly(): void
    {
        $staff = BasicInformation::factory()->create();
        $admin = $this->actor();
        $zenith = $this->bank('Zenith Bank', '057');

        $this->save($admin, $staff);
        $this->save($admin, $staff, $zenith);

        $this->assertSame(1, StaffBankAccount::count());
        $this->assertSame($zenith->id, StaffBankAccount::sole()->bank_id);
    }

    public function test_a_direct_move_is_validated(): void
    {
        $admin = $this->actor();
        $this->save($admin, BasicInformation::factory()->create());
        $account = StaffBankAccount::sole();
        $zenith = $this->bank('Zenith Bank', '057');

        $this->moveTo($admin, $account, null)->assertSessionHasErrors('bank_id');
        $this->moveTo($admin, $account, $account->bank)->assertSessionHasErrors('bank_id');
        $this->moveTo($admin, $account, $zenith, ['bank_id' => 9999])->assertSessionHasErrors('bank_id');
        $this->moveTo($admin, $account, $zenith, ['account_number' => '123'])->assertSessionHasErrors('account_number');
    }

    public function test_nobody_else_moves_an_officer(): void
    {
        [$account, $zenith] = $this->accountAndAnotherBank();

        foreach (['HOD GAP', 'Registry Officer', 'Commissioner', 'User'] as $role) {
            $this->moveTo($this->actor($role), $account, $zenith)->assertForbidden();
        }

        $this->assertNotSame($zenith->id, $account->fresh()->bank_id);
    }

    public function test_moving_the_last_staff_off_a_bank_lets_it_be_removed(): void
    {
        [$account, $zenith] = $this->accountAndAnotherBank();
        $first = $account->bank;
        $admin = $this->actor();

        $this->actingAs($admin)->post(route('banks.remove', $first->id))->assertSessionHasErrors('bank');

        $this->moveTo($admin, $account, $zenith);

        $this->actingAs($admin)->post(route('banks.remove', $first->id))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('banks', ['id' => $first->id]);
    }

    public function test_the_accounts_held_with_a_bank_can_be_listed_from_the_banks_page(): void
    {
        $admin = $this->actor();
        $first = $this->bank();
        $zenith = $this->bank('Zenith Bank', '057');
        $this->save($admin, BasicInformation::factory()->create(['surname' => 'AtFirst']), $first);
        $this->save($admin, BasicInformation::factory()->create(['surname' => 'AtZenith']), $zenith);

        $this->actingAs($admin)->get(route('banks'))
            ->assertSee(route('staff-accounts', ['bank' => $first->id]))
            ->assertSee('Move these staff to another bank');

        $response = $this->actingAs($admin)->get(route('staff-accounts', ['bank' => $first->id]))->assertOk()
            ->assertSee('Showing the accounts held with')
            ->assertSee('Change Bank');

        $this->assertSame(['AtFirst'], $response->viewData('accounts')->getCollection()->pluck('staff.surname')->all());
    }

    public function test_change_bank_opens_one_modal_and_its_form_is_not_inside_the_table(): void
    {
        $admin = $this->actor();
        $this->save($admin, BasicInformation::factory()->create(['surname' => 'FirstOne']));
        $this->save($admin, BasicInformation::factory()->create(['surname' => 'SecondOne']), $this->bank('Zenith Bank', '057'));

        $html = $this->actingAs($admin)->get(route('staff-accounts'))->assertOk()->getContent();

        // A button per row, and a single modal carrying the form.
        $this->assertSame(2, substr_count($html, '<button type="button" data-change-bank'));
        $this->assertSame(1, substr_count($html, '<dialog id="change-bank-modal"'));

        // Nothing posting to the transfer route sits between the table's tags.
        $table = substr($html, strpos($html, '<table'), strpos($html, '</table>') - strpos($html, '<table'));
        $this->assertStringNotContainsString('<form', $table);
        $this->assertStringNotContainsString('<select', $table);
    }

    public function test_a_refused_change_reopens_the_modal_with_the_reason(): void
    {
        $admin = $this->actor();
        $this->save($admin, BasicInformation::factory()->create());
        $account = StaffBankAccount::sole();
        $zenith = $this->bank('Zenith Bank', '057');

        $this->actingAs($admin)->from(route('staff-accounts'))->post(route('staff-accounts.transfer', $account->id), [
            'transfer_for' => $account->id, 'bank_id' => $zenith->id, 'account_number' => '123',
        ])->assertRedirect(route('staff-accounts'));

        $this->actingAs($admin)->get(route('staff-accounts'))
            ->assertSee('An account number is 10 digits.')
            ->assertSee('again = document.querySelector', false);
    }

    public function test_change_bank_is_not_offered_where_there_is_no_other_bank(): void
    {
        $this->save($this->actor(), BasicInformation::factory()->create());

        $this->actingAs($this->actor())->get(route('staff-accounts'))->assertDontSee('Change Bank');
    }

    /* ----------------------------------------- staff ask, and it is decided */

    /** A staff (`User`) account, with or without a bank account on record. */
    private function staffMember(bool $withAccount = true, ?Bank $bank = null): User
    {
        $staff = BasicInformation::factory()->create(['surname' => 'Asking']);
        $user = User::factory()->create(['basic_information_ulid' => $staff->ulid, 'role' => 'User']);

        if ($withAccount) {
            StaffBankAccount::create([
                'basic_information_ulid' => $staff->ulid,
                'bank_id' => ($bank ?? $this->bank())->id,
                'account_number' => '0123456789',
            ]);
        }

        return $user;
    }

    private function ask(User $user, ?Bank $bank, array $overrides = [])
    {
        return $this->actingAs($user)->post(route('my-bank-account.store'), array_merge([
            'bank_id' => $bank?->id, 'account_number' => '9876543210',
        ], $overrides));
    }

    private function review(User $viewer, BankAccountChange $change, string $decision = 'approved')
    {
        return $this->actingAs($viewer)->post(route('staff-accounts.review', $change->id), ['decision' => $decision]);
    }

    public function test_a_staff_member_sees_their_account_and_can_open_the_page_from_their_menu(): void
    {
        $user = $this->staffMember();

        $profile = collect(Menu::forUser($user))->firstWhere('label', 'Profile');
        $this->assertContains('Bank Account', array_column($profile['children'], 'label'));

        $this->actingAs($user)->get(route('my-bank-account'))
            ->assertOk()->assertSee('First Bank of Nigeria')->assertSee('011151003')->assertSee('0123456789');
    }

    public function test_a_staff_member_only_ever_sees_their_own_account(): void
    {
        $user = $this->staffMember();
        $other = $this->staffMember(true, $this->bank('Zenith Bank', '057'));
        StaffBankAccount::where('basic_information_ulid', $other->basic_information_ulid)->update(['account_number' => '5555555555']);

        $this->actingAs($user)->get(route('my-bank-account'))
            ->assertSee('0123456789')->assertDontSee('5555555555');
    }

    public function test_asking_creates_a_request_and_changes_nothing(): void
    {
        $user = $this->staffMember();
        $zenith = $this->bank('Zenith Bank', '057');
        $originalBank = StaffBankAccount::sole()->bank_id;

        $this->ask($user, $zenith)->assertRedirect(route('my-bank-account'))->assertSessionHas('status');

        $change = BankAccountChange::sole();
        $this->assertSame('pending', $change->status);
        $this->assertSame($zenith->id, $change->to_bank_id);
        $this->assertSame($originalBank, $change->from_bank_id);

        $this->assertSame($originalBank, StaffBankAccount::sole()->bank_id);
        $this->assertSame('0123456789', StaffBankAccount::sole()->account_number);
    }

    public function test_the_head_of_finance_and_the_administrators_are_told_and_nobody_else(): void
    {
        $user = $this->staffMember();
        $head = $this->actor('HOD Finance & Account');
        $admin = $this->actor();
        $outsider = $this->actor('HOD GAP');

        $this->ask($user, $this->bank('Zenith Bank', '057'));

        $this->assertSame(1, \App\Models\Notification::where('user_id', $head->id)->count());
        $this->assertSame(1, \App\Models\Notification::where('user_id', $admin->id)->count());
        $this->assertSame(0, \App\Models\Notification::where('user_id', $outsider->id)->count());
        $this->assertSame(0, \App\Models\Notification::where('user_id', $user->id)->count());
        $this->assertSame(route('staff-accounts'), \App\Models\Notification::where('user_id', $head->id)->value('url'));
    }

    public function test_someone_with_no_account_yet_can_ask_to_be_paid_through_a_bank(): void
    {
        $user = $this->staffMember(false);
        $zenith = $this->bank('Zenith Bank', '057');

        $this->ask($user, $zenith)->assertSessionHasNoErrors();
        $this->assertNull(BankAccountChange::sole()->from_bank_id);

        $this->review($this->actor('HOD Finance & Account'), BankAccountChange::sole());

        $this->assertSame($zenith->id, StaffBankAccount::sole()->bank_id);
        $this->assertSame($user->basic_information_ulid, StaffBankAccount::sole()->basic_information_ulid);
    }

    public function test_the_head_of_finance_approves_and_it_is_recorded_and_the_officer_told(): void
    {
        $user = $this->staffMember();
        $zenith = $this->bank('Zenith Bank', '057');
        $head = $this->actor('HOD Finance & Account');

        $this->ask($user, $zenith);
        $this->review($head, BankAccountChange::sole())->assertRedirect()->assertSessionHas('status');

        $this->assertSame($zenith->id, StaffBankAccount::sole()->bank_id);
        $this->assertSame('9876543210', StaffBankAccount::sole()->account_number);

        $change = BankAccountChange::sole();
        $this->assertSame('approved', $change->status);
        $this->assertSame($head->id, $change->reviewed_by);
        $this->assertSame(1, \App\Models\Notification::where('user_id', $user->id)
            ->where('title', 'like', '%approved%')->count());
    }

    public function test_the_administrator_can_decide_one_too(): void
    {
        $user = $this->staffMember();
        $zenith = $this->bank('Zenith Bank', '057');

        $this->ask($user, $zenith);
        $this->review($this->actor(), BankAccountChange::sole());

        $this->assertSame($zenith->id, StaffBankAccount::sole()->bank_id);
    }

    public function test_rejecting_leaves_the_account_alone_and_tells_the_officer(): void
    {
        $user = $this->staffMember();
        $originalBank = StaffBankAccount::sole()->bank_id;

        $this->ask($user, $this->bank('Zenith Bank', '057'));
        $this->review($this->actor('HOD Finance & Account'), BankAccountChange::sole(), 'rejected');

        $this->assertSame($originalBank, StaffBankAccount::sole()->bank_id);
        $this->assertSame('0123456789', StaffBankAccount::sole()->account_number);
        $this->assertSame('rejected', BankAccountChange::sole()->status);
        $this->assertSame(1, \App\Models\Notification::where('user_id', $user->id)
            ->where('title', 'like', '%rejected%')->count());
    }

    public function test_nobody_else_can_decide_one(): void
    {
        $this->ask($this->staffMember(), $this->bank('Zenith Bank', '057'));

        foreach (['HOD GAP', 'Registry Officer', 'Commissioner', 'User'] as $role) {
            $this->review($this->actor($role), BankAccountChange::sole())->assertForbidden();
        }

        $this->assertSame('pending', BankAccountChange::sole()->status);
    }

    public function test_an_approver_cannot_decide_their_own_request(): void
    {
        $admin = $this->actor();
        StaffBankAccount::create([
            'basic_information_ulid' => $admin->basic_information_ulid,
            'bank_id' => $this->bank()->id, 'account_number' => '0123456789',
        ]);

        $this->ask($admin, $this->bank('Zenith Bank', '057'))->assertSessionHasNoErrors();
        $this->review($admin, BankAccountChange::sole())->assertForbidden();

        $this->assertSame('pending', BankAccountChange::sole()->status);
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $this->ask($this->staffMember(), $this->bank('Zenith Bank', '057'));
        $change = BankAccountChange::sole();

        $this->review($this->actor('HOD Finance & Account'), $change, 'rejected');
        $this->review($this->actor(), $change->fresh())->assertSessionHasErrors('decision');

        $this->assertSame('rejected', $change->fresh()->status);
    }

    public function test_only_one_request_waits_per_officer(): void
    {
        $user = $this->staffMember();
        $zenith = $this->bank('Zenith Bank', '057');
        $access = $this->bank('Access Bank', '044');

        $this->ask($user, $zenith);
        $this->ask($user, $access)->assertSessionHasErrors('bank_id');

        $this->assertSame(1, BankAccountChange::count());
        $this->actingAs($user)->get(route('my-bank-account'))->assertSee('already have a request waiting');
    }

    public function test_a_request_is_validated(): void
    {
        $user = $this->staffMember();
        $zenith = $this->bank('Zenith Bank', '057');

        $this->ask($user, null)->assertSessionHasErrors('bank_id');
        $this->ask($user, StaffBankAccount::sole()->bank)->assertSessionHasErrors('bank_id');
        $this->ask($user, $zenith, ['bank_id' => 9999])->assertSessionHasErrors('bank_id');
        $this->ask($user, $zenith, ['account_number' => '123'])->assertSessionHasErrors('account_number');
        $this->ask($user, $zenith, ['account_number' => ''])->assertSessionHasErrors('account_number');

        $this->assertSame(0, BankAccountChange::count());
    }

    public function test_the_request_page_says_so_when_no_banks_are_set_up(): void
    {
        $user = $this->staffMember(false);

        $this->actingAs($user)->get(route('my-bank-account'))
            ->assertOk()->assertSee('No banks are available yet');
    }

    public function test_staff_accounts_shows_the_requests_with_decision_buttons_to_those_who_may_decide(): void
    {
        $this->ask($this->staffMember(), $this->bank('Zenith Bank', '057'));

        $this->actingAs($this->actor('HOD Finance & Account'))->get(route('staff-accounts'))
            ->assertSee('Requests from Staff')->assertSee('Asking')->assertSee('name="decision"', false);

        $this->actingAs($this->actor())->get(route('staff-accounts'))
            ->assertSee('Requests from Staff')->assertSee('name="decision"', false);
    }

    public function test_the_staff_requests_card_comes_first_and_is_amber_with_a_darker_header(): void
    {
        $this->ask($this->staffMember(), $this->bank('Zenith Bank', '057'));

        $html = $this->actingAs($this->actor())->get(route('staff-accounts'))->assertOk()->getContent();

        $requests = strpos($html, 'Requests from Staff');
        $record = strpos($html, 'Record a Staff Account');
        $recorded = strpos($html, 'Recorded Accounts');

        $this->assertNotFalse($requests);
        $this->assertLessThan($record, $requests);
        $this->assertLessThan($recorded, $record);

        $this->assertStringContainsString('bg-[#FFB300]', $html);
        $this->assertStringContainsString('bg-[#E69500]', $html);
    }

    public function test_a_bank_with_a_request_waiting_cannot_be_removed(): void
    {
        $zenith = $this->bank('Zenith Bank', '057');
        $this->ask($this->staffMember(), $zenith);

        $this->actingAs($this->actor())->post(route('banks.remove', $zenith->id))->assertSessionHasErrors('bank');
        $this->assertDatabaseHas('banks', ['id' => $zenith->id]);
    }

    /* --------------------------------------------------------------- access */

    public function test_the_head_of_finance_and_account_keeps_them_too(): void
    {
        $head = $this->actor('HOD Finance & Account');

        $finance = collect(Menu::forUser($head))->firstWhere('label', 'Finance/Account');
        $this->assertContains('Staff Accounts', array_column($finance['children'], 'label'));

        $this->actingAs($head)->get(route('staff-accounts'))->assertOk();
        $this->save($head, BasicInformation::factory()->create())->assertSessionHasNoErrors();
    }

    public function test_nobody_else_is_offered_or_admitted(): void
    {
        $staff = BasicInformation::factory()->create();
        $bank = $this->bank();

        foreach (['User', 'HOD GAP', 'Registry Officer', 'HOD ICT', 'Commissioner', 'Administrative Secretary'] as $role) {
            $viewer = $this->actor($role);

            $labels = collect(Menu::forUser($viewer))
                ->flatMap(fn ($g) => array_column($g['children'] ?? [], 'label'))->all();
            $this->assertNotContains('Staff Accounts', $labels, $role);

            $this->actingAs($viewer)->get(route('staff-accounts'))->assertForbidden();
            $this->save($viewer, $staff, $bank)->assertForbidden();
        }

        $this->assertSame(0, StaffBankAccount::count());
    }
}
