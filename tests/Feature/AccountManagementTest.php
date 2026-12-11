<?php

namespace Tests\Feature;

use App\Models\BasicInformation;
use App\Models\GapDelegate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The Administrator opens logins for staff, gives them roles, and issues
 * random passwords — instead of that being done by hand.
 */
class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create()->ulid,
            'role' => 'Administrator',
        ]);
    }

    private function account(string $role = 'User'): User
    {
        return User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create()->ulid,
            'role' => $role,
        ]);
    }

    /* ------------------------------------------------------- the generator */

    public function test_the_form_offers_a_random_password_generator_with_show_and_copy(): void
    {
        // The form is only shown while some officer has no account yet.
        BasicInformation::factory()->create();

        $this->actingAs($this->admin())->get(route('users-roles'))
            ->assertOk()
            ->assertSee('Generate Random Password')
            ->assertSee('data-generate-password', false)
            ->assertSee('data-toggle-password', false)
            ->assertSee('data-copy="#password"', false)
            ->assertSee('crypto.getRandomValues', false);
    }

    public function test_an_officer_is_given_a_login_with_a_generated_password_and_a_role(): void
    {
        $admin = $this->admin();
        $staff = BasicInformation::factory()->create(['surname' => 'Newlogin']);
        $password = 'Kd7mQw2xTb9Z';

        $this->actingAs($admin)->post(route('users-roles.store'), [
            'basic_information_ulid' => $staff->ulid,
            'username' => 'n.newlogin', 'email' => 'newlogin@inec.gov.ng',
            'password' => $password, 'password_confirmation' => $password,
            'role' => 'Registry Officer', 'is_active' => 1,
        ])->assertRedirect(route('users-roles'));

        $account = User::where('username', 'n.newlogin')->firstOrFail();

        $this->assertSame('Registry Officer', $account->role);
        $this->assertSame($staff->ulid, $account->basic_information_ulid);
        $this->assertTrue(Hash::check($password, $account->password));
    }

    /* --------------------------------------------------------- changing role */

    public function test_the_administrator_gives_an_existing_account_another_role(): void
    {
        $account = $this->account('User');

        $this->actingAs($this->admin())->post(route('users-roles.role', $account), ['role' => 'Registry Officer'])
            ->assertRedirect(route('users-roles'))->assertSessionHas('status');

        $this->assertSame('Registry Officer', $account->fresh()->role);
    }

    public function test_permissions_the_new_role_does_not_allow_are_dropped(): void
    {
        $account = $this->account('User');
        $account->update(['permissions' => json_encode(['view', 'edit'])]);

        // Granting a role nothing leaves the account with nothing it may hold.
        $role = \App\Models\Role::where('role', 'Registry Officer')->first();
        $role->revoke(array_keys(\App\Http\Controllers\ConfigurationController::PERMISSIONS));

        $this->actingAs($this->admin())->post(route('users-roles.role', $account), ['role' => 'Registry Officer']);

        $this->assertSame([], json_decode($account->fresh()->permissions, true));
    }

    public function test_an_unknown_role_is_refused(): void
    {
        $account = $this->account('User');

        $this->actingAs($this->admin())->post(route('users-roles.role', $account), ['role' => 'Emperor'])
            ->assertSessionHasErrors('role');

        $this->assertSame('User', $account->fresh()->role);
    }

    public function test_the_administrator_cannot_change_their_own_role(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('users-roles.role', $admin), ['role' => 'User'])
            ->assertSessionHasErrors('account');

        $this->assertSame('Administrator', $admin->fresh()->role);
    }

    public function test_another_administrator_can_be_moved_to_a_different_role(): void
    {
        $other = $this->account('Administrator');

        $this->actingAs($this->admin())->post(route('users-roles.role', $other), ['role' => 'User'])
            ->assertSessionHasNoErrors();

        $this->assertSame('User', $other->fresh()->role);
        $this->assertFalse((bool) $other->fresh()->is_admin);
    }

    public function test_a_delegate_must_be_withdrawn_before_their_role_is_changed(): void
    {
        $head = $this->account('HOD GAP');
        $delegate = $this->account('User');
        GapDelegate::create([
            'basic_information_ulid' => $delegate->basic_information_ulid,
            'designated_by' => $head->basic_information_ulid,
        ]);
        $delegate->role = 'Registry Officer';
        $delegate->save();

        $this->actingAs($this->admin())->post(route('users-roles.role', $delegate), ['role' => 'User'])
            ->assertSessionHasErrors('account');

        $this->assertSame('Registry Officer', $delegate->fresh()->role);
    }

    /* ---------------------------------------------------- issuing a password */

    public function test_a_password_is_reissued_randomly_and_shown_once(): void
    {
        $account = $this->account('User');
        $account->update(['password' => 'OldPassword123']);
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('users-roles.reset-password', $account))
            ->assertRedirect(route('users-roles'))
            ->assertSessionHas('issued_password');

        $issued = session('issued_password');

        $this->assertSame($account->username, $issued['username']);
        $this->assertSame(12, strlen($issued['password']));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{12}$/', $issued['password']);

        // It works, the old one no longer does, and only the hash is stored.
        $this->assertTrue(Hash::check($issued['password'], $account->fresh()->password));
        $this->assertFalse(Hash::check('OldPassword123', $account->fresh()->password));
        $this->assertNotSame($issued['password'], $account->fresh()->password);

        // Shown on the next page load, and gone after it.
        $this->actingAs($admin)->get(route('users-roles'))->assertSee($issued['password'])->assertSee('New Password Issued');
        $this->actingAs($admin)->get(route('users-roles'))->assertDontSee($issued['password']);
    }

    public function test_each_reissue_is_different(): void
    {
        $account = $this->account('User');
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('users-roles.reset-password', $account));
        $first = session('issued_password')['password'];
        $this->actingAs($admin)->post(route('users-roles.reset-password', $account));

        $this->assertNotSame($first, session('issued_password')['password']);
    }

    /* ----------------------------------------------------------------- access */

    public function test_only_the_administrator_may_do_any_of_it(): void
    {
        $account = $this->account('User');

        foreach (['HOD Finance & Account', 'HOD GAP', 'Registry Officer', 'User'] as $role) {
            $viewer = $this->account($role);

            $this->actingAs($viewer)->post(route('users-roles.role', $account), ['role' => 'Registry Officer'])->assertForbidden();
            $this->actingAs($viewer)->post(route('users-roles.reset-password', $account))->assertForbidden();
        }

        $this->assertSame('User', $account->fresh()->role);
    }
}
