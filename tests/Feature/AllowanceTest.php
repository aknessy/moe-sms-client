<?php

namespace Tests\Feature;

use App\Models\Allowance;
use App\Models\BasicInformation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Finance/Account's Allowances: a type of extra pay, at a grade level, for an amount. */
class AllowanceTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role = 'Administrator'): User
    {
        return User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create([
                'department' => 'Department of Finance and Account',
            ])->ulid,
            'role' => $role,
        ]);
    }

    private function add(User $viewer, array $overrides = [])
    {
        return $this->actingAs($viewer)->post(route('allowances.store'), array_merge([
            'type' => 'Housing', 'grade_level' => 8, 'amount' => '120000.50',
        ], $overrides));
    }

    public function test_the_page_has_the_form_and_lists_what_is_saved(): void
    {
        Allowance::create(['type' => 'Transport', 'grade_level' => 10, 'amount' => 60000]);
        Allowance::create(['type' => 'Housing', 'grade_level' => 8, 'amount' => 120000.5]);

        $html = $this->actingAs($this->actor())->get(route('allowances'))->assertOk()
            ->assertSee('Add an Allowance')->assertSee('Allowance Type')->assertSee('Grade Level')
            ->assertSee('Housing')->assertSee('Transport')->assertSee('GL 08')->assertSee('GL 10')
            ->assertSee('₦120,000.50')->assertSee('₦60,000.00')->getContent();

        // By type, so Housing comes before Transport; no GL 11 to choose.
        $this->assertLessThan(strpos($html, 'Transport</td>'), strpos($html, 'Housing</td>'));
        $this->assertStringNotContainsString('>GL 11<', $html);
    }

    public function test_an_allowance_is_added(): void
    {
        $this->add($this->actor())->assertRedirect(route('allowances'))->assertSessionHas('status');

        $row = Allowance::first();
        $this->assertSame('Housing', $row->type);
        $this->assertSame(8, $row->grade_level);
        $this->assertSame('120000.50', $row->amount);
    }

    public function test_the_same_type_can_be_set_for_other_grade_levels_but_not_twice_for_one(): void
    {
        $admin = $this->actor();
        $this->add($admin)->assertSessionHasNoErrors();
        $this->add($admin, ['grade_level' => 9])->assertSessionHasNoErrors();
        $this->add($admin, ['type' => 'Transport'])->assertSessionHasNoErrors();
        $this->add($admin, ['amount' => '1'])->assertSessionHasErrors('type');

        $this->assertSame(3, Allowance::count());
    }

    public function test_it_is_validated(): void
    {
        $admin = $this->actor();

        $this->add($admin, ['type' => ' '])->assertSessionHasErrors('type');
        $this->add($admin, ['grade_level' => ''])->assertSessionHasErrors('grade_level');
        $this->add($admin, ['grade_level' => 11])->assertSessionHasErrors('grade_level');
        $this->add($admin, ['grade_level' => 18])->assertSessionHasErrors('grade_level');
        $this->add($admin, ['amount' => ''])->assertSessionHasErrors('amount');
        $this->add($admin, ['amount' => 'lots'])->assertSessionHasErrors('amount');
        $this->add($admin, ['amount' => '-5'])->assertSessionHasErrors('amount');

        $this->assertSame(0, Allowance::count());
    }

    public function test_the_edit_page_is_filled_in_and_a_change_is_saved(): void
    {
        $admin = $this->actor();
        $allowance = Allowance::create(['type' => 'Housing', 'grade_level' => 8, 'amount' => 120000]);

        $this->actingAs($admin)->get(route('allowances'))->assertSee(route('allowances.edit', $allowance->id));
        $this->actingAs($admin)->get(route('allowances.edit', $allowance->id))->assertOk()
            ->assertSee('Edit Housing Allowance')->assertSee('value="Housing"', false)->assertSee('120000.00');

        $this->actingAs($admin)->post(route('allowances.update', $allowance->id), [
            'type' => 'Rent', 'grade_level' => 9, 'amount' => '150000',
        ])->assertRedirect(route('allowances'))->assertSessionHas('status');

        $fresh = $allowance->fresh();
        $this->assertSame(['Rent', 9, '150000.00'], [$fresh->type, $fresh->grade_level, $fresh->amount]);
        $this->assertSame(1, Allowance::count());
    }

    public function test_an_edit_may_keep_its_own_type_and_grade_but_not_take_anothers(): void
    {
        $admin = $this->actor();
        $mine = Allowance::create(['type' => 'Housing', 'grade_level' => 8, 'amount' => 1]);
        Allowance::create(['type' => 'Housing', 'grade_level' => 9, 'amount' => 2]);

        $this->actingAs($admin)->post(route('allowances.update', $mine->id), [
            'type' => 'Housing', 'grade_level' => 8, 'amount' => '5',
        ])->assertSessionHasNoErrors();
        $this->assertSame('5.00', $mine->fresh()->amount);

        $this->actingAs($admin)->post(route('allowances.update', $mine->id), [
            'type' => 'Housing', 'grade_level' => 9, 'amount' => '5',
        ])->assertSessionHasErrors('type');
        $this->assertSame(8, $mine->fresh()->grade_level);
    }

    public function test_an_allowance_can_be_removed(): void
    {
        $allowance = Allowance::create(['type' => 'Housing', 'grade_level' => 8, 'amount' => 1]);

        $this->actingAs($this->actor())->post(route('allowances.remove', $allowance->id))
            ->assertRedirect(route('allowances'));

        $this->assertSame(0, Allowance::count());
    }

    public function test_the_head_of_finance_manages_them(): void
    {
        $this->add($this->actor('HOD Finance & Account'))->assertSessionHasNoErrors();
        $this->assertSame(1, Allowance::count());
    }

    public function test_others_who_have_the_page_read_it_but_cannot_change_anything(): void
    {
        $allowance = Allowance::create(['type' => 'Housing', 'grade_level' => 8, 'amount' => 1]);

        foreach (['Registry Officer', 'HOD GAP'] as $role) {
            $viewer = $this->actor($role);

            $this->actingAs($viewer)->get(route('allowances'))->assertOk()
                ->assertSee('Housing')->assertDontSee('Add an Allowance')->assertDontSee('>Edit<', false);

            $this->add($viewer)->assertForbidden();
            $this->actingAs($viewer)->get(route('allowances.edit', $allowance->id))->assertForbidden();
            $this->actingAs($viewer)->post(route('allowances.update', $allowance->id), [
                'type' => 'X', 'grade_level' => 8, 'amount' => 2,
            ])->assertForbidden();
            $this->actingAs($viewer)->post(route('allowances.remove', $allowance->id))->assertForbidden();
        }

        $this->assertSame('Housing', $allowance->fresh()->type);
        $this->assertSame(1, Allowance::count());
    }
}
