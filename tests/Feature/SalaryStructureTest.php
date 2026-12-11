<?php

namespace Tests\Feature;

use App\Models\BasicInformation;
use App\Models\Department;
use App\Models\SalaryScale;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Finance/Account's Salary Structure: the current pay scale and a way to
 * switch to another, with the scales themselves added in Settings by the
 * Administrator or the head of Finance & Account.
 */
class SalaryStructureTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role = 'Administrator', string $department = 'Department of Finance and Account'): User
    {
        return User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create(['department' => $department])->ulid,
            'role' => $role,
        ]);
    }

    private function structure(string $name, bool $current = false, array $cells = [[8, 1, 500000], [8, 2, 520000], [10, 1, 800000]]): SalaryStructure
    {
        $structure = SalaryStructure::create([
            'name' => $name, 'effective_from' => '2026-01-01', 'description' => 'A scale.',
        ]);

        foreach ($cells as [$grade, $step, $amount]) {
            SalaryScale::create(['salary_structure_id' => $structure->id, 'grade_level' => $grade, 'step' => $step, 'annual_basic' => $amount]);
        }

        if ($current) {
            $structure->makeCurrent();
        }

        return $structure;
    }

    private function add(User $viewer, array $overrides = [])
    {
        return $this->actingAs($viewer)->post(route('salary-structures.store'), array_merge([
            'name' => 'CONPSS 2026',
            'effective_from' => '2026-01-01',
            'amounts' => [8 => [1 => '500000', 2 => '520000'], 10 => [1 => '800000']],
        ], $overrides));
    }

    /* -------------------------------------------------------------- the card */

    public function test_with_none_set_up_the_card_says_so(): void
    {
        $this->actingAs($this->actor())->get(route('salary-structure'))
            ->assertOk()
            ->assertSee('No salary structure has been set up yet')
            ->assertSee(route('salary-structures'));
    }

    public function test_the_card_shows_the_current_structure_and_what_it_covers(): void
    {
        $this->structure('CONPSS 2026', true);

        $this->actingAs($this->actor())->get(route('salary-structure'))
            ->assertOk()
            ->assertSee('Current Salary Structure')
            ->assertSee('CONPSS 2026')
            ->assertSee('GL 08')->assertSee('GL 10')
            ->assertSee('₦500,000.00')->assertSee('₦800,000.00');
    }

    public function test_the_card_wears_the_sidebars_green_with_a_darker_header(): void
    {
        $this->structure('CONPSS 2026', true);

        $html = $this->actingAs($this->actor())->get(route('salary-structure'))->getContent();

        $this->assertStringContainsString('bg-[#2E7D32] border-[#2E7D32]', $html);
        $this->assertStringContainsString('bg-[#1B5E20]', $html);
    }

    public function test_the_dropdown_offers_the_other_structures_and_not_the_current_one(): void
    {
        $this->structure('Current One', true);
        $this->structure('Next One');

        $response = $this->actingAs($this->actor())->get(route('salary-structure'))->assertOk();

        $this->assertSame(['Next One'], $response->viewData('others')->pluck('name')->all());
        $response->assertSee('Switch to another salary structure')->assertSee('Next One (effective');
    }

    /* --------------------------------------------------------------- switching */

    public function test_switching_makes_the_chosen_one_current_and_only_it(): void
    {
        $first = $this->structure('First', true);
        $second = $this->structure('Second');

        $this->actingAs($this->actor())->post(route('salary-structure.switch'), ['salary_structure_id' => $second->id])
            ->assertRedirect(route('salary-structure'))->assertSessionHas('status');

        $this->assertTrue($second->fresh()->is_current);
        $this->assertFalse($first->fresh()->is_current);
        $this->assertSame(1, SalaryStructure::where('is_current', true)->count());
    }

    public function test_switching_to_the_current_one_or_nothing_is_refused(): void
    {
        $current = $this->structure('Current', true);
        $admin = $this->actor();

        $this->actingAs($admin)->post(route('salary-structure.switch'), ['salary_structure_id' => $current->id])
            ->assertSessionHasErrors('salary_structure_id');
        $this->actingAs($admin)->post(route('salary-structure.switch'), ['salary_structure_id' => ''])
            ->assertSessionHasErrors('salary_structure_id');
        $this->actingAs($admin)->post(route('salary-structure.switch'), ['salary_structure_id' => 9999])
            ->assertSessionHasErrors('salary_structure_id');
    }

    public function test_the_head_of_finance_and_account_switches_too(): void
    {
        $this->structure('First', true);
        $second = $this->structure('Second');

        $this->actingAs($this->actor('HOD Finance & Account'))
            ->post(route('salary-structure.switch'), ['salary_structure_id' => $second->id])->assertSessionHasNoErrors();

        $this->assertTrue($second->fresh()->is_current);
    }

    public function test_others_read_the_card_without_a_way_to_switch_and_cannot_post(): void
    {
        $this->structure('First', true);
        $second = $this->structure('Second');

        // A Registry Officer reaches the page through their menu: they read it.
        $reader = $this->actor('Registry Officer');
        $this->actingAs($reader)->get(route('salary-structure'))
            ->assertOk()->assertSee('First')->assertDontSee('Switch to another salary structure');

        foreach (['Registry Officer', 'HOD GAP', 'User'] as $role) {
            $this->actingAs($this->actor($role))
                ->post(route('salary-structure.switch'), ['salary_structure_id' => $second->id])->assertForbidden();
        }

        $this->assertFalse($second->fresh()->is_current);
    }

    /* ------------------------------------------------------------------ setup */

    public function test_the_setup_page_offers_the_form_and_a_grid_of_every_grade_level_and_step(): void
    {
        $html = $this->actingAs($this->actor())->get(route('salary-structures'))->assertOk()
            ->assertSee('Add a Salary Structure')->getContent();

        $this->assertStringContainsString('name="amounts[1][1]"', $html);
        $this->assertStringContainsString('name="amounts[17][15]"', $html);
        $this->assertStringNotContainsString('name="amounts[18][1]"', $html);
        $this->assertStringNotContainsString('name="amounts[1][16]"', $html);
    }

    public function test_the_grids_header_row_holds_to_the_top_of_its_scrolling_box(): void
    {
        $html = $this->actingAs($this->actor())->get(route('salary-structures'))->getContent();

        // A box that scrolls vertically, with every header cell stuck to its top.
        $this->assertStringContainsString('max-h-[75vh] overflow-auto', $html);

        // Its stacking stays inside the box, below the page's sticky navigation bar.
        $this->assertStringContainsString('class="isolate mt-2 max-h-[75vh]', $html);
        $this->assertSame(16, substr_count($html, 'sticky top-0'));
        $this->assertStringContainsString('sticky left-0 top-0 z-20', $html);
    }

    public function test_a_structure_is_added_with_only_the_cells_filled_in(): void
    {
        $this->add($this->actor())->assertRedirect(route('salary-structures'))->assertSessionHas('status');

        $structure = SalaryStructure::sole();
        $this->assertSame('CONPSS 2026', $structure->name);
        $this->assertSame(3, $structure->scales()->count());
        $this->assertEquals(520000, $structure->scales()->where('grade_level', 8)->where('step', 2)->value('annual_basic'));
    }

    public function test_the_first_one_is_current_and_later_ones_are_not(): void
    {
        $admin = $this->actor();

        $this->add($admin);
        $this->assertTrue(SalaryStructure::where('name', 'CONPSS 2026')->first()->is_current);

        $this->add($admin, ['name' => 'CONPSS 2027']);
        $this->assertFalse(SalaryStructure::where('name', 'CONPSS 2027')->first()->is_current);
        $this->assertSame(1, SalaryStructure::where('is_current', true)->count());
    }

    public function test_a_structure_is_validated(): void
    {
        $admin = $this->actor();
        $this->structure('Taken');

        $this->add($admin, ['name' => ''])->assertSessionHasErrors('name');
        $this->add($admin, ['name' => 'Taken'])->assertSessionHasErrors('name');
        $this->add($admin, ['effective_from' => ''])->assertSessionHasErrors('effective_from');
        $this->add($admin, ['amounts' => [8 => [1 => '-5']]])->assertSessionHasErrors('amounts.8.1');
        $this->add($admin, ['amounts' => [8 => [1 => 'lots']]])->assertSessionHasErrors('amounts.8.1');

        // Nothing filled in at all.
        $this->add($admin, ['amounts' => [8 => [1 => '', 2 => '']]])->assertSessionHasErrors('amounts');

        $this->assertSame(1, SalaryStructure::count());
    }

    public function test_cells_outside_the_real_grade_levels_and_steps_are_ignored(): void
    {
        $this->add($this->actor(), ['amounts' => [8 => [1 => '500000'], 40 => [1 => '1'], 9 => [99 => '1']]]);

        $this->assertSame(1, SalaryStructure::sole()->scales()->count());
    }

    public function test_a_structure_not_in_force_can_be_removed_but_the_current_one_cannot(): void
    {
        $current = $this->structure('Current', true);
        $spare = $this->structure('Spare');
        $admin = $this->actor();

        $this->actingAs($admin)->post(route('salary-structures.remove', $spare->id))->assertRedirect(route('salary-structures'));
        $this->assertDatabaseMissing('salary_structures', ['id' => $spare->id]);
        $this->assertDatabaseMissing('salary_scales', ['salary_structure_id' => $spare->id]);

        $this->actingAs($admin)->post(route('salary-structures.remove', $current->id))->assertSessionHasErrors('structure');
        $this->assertDatabaseHas('salary_structures', ['id' => $current->id]);
    }

    /* ----------------------------------------------------------------- access */

    public function test_the_administrator_and_the_head_of_finance_and_account_keep_the_setup(): void
    {
        foreach (['Administrator', 'HOD Finance & Account'] as $role) {
            $viewer = $this->actor($role);

            $this->actingAs($viewer)->get(route('salary-structures'))->assertOk();
            $this->add($viewer, ['name' => "By {$role}"])->assertSessionHasNoErrors();
        }

        $this->assertSame(2, SalaryStructure::count());
    }

    public function test_nobody_else_may_open_or_use_the_setup(): void
    {
        $structure = $this->structure('Kept');

        foreach (['HOD GAP', 'Registry Officer', 'HOD ICT', 'Commissioner', 'User'] as $role) {
            $viewer = $this->actor($role);

            $this->actingAs($viewer)->get(route('salary-structures'))->assertForbidden();
            $this->add($viewer, ['name' => "By {$role}"])->assertForbidden();
            $this->actingAs($viewer)->post(route('salary-structures.remove', $structure->id))->assertForbidden();
        }

        $this->assertSame(['Kept'], SalaryStructure::pluck('name')->all());
    }

    public function test_the_delegate_of_the_head_of_finance_cannot_use_the_setup_or_switch(): void
    {
        Department::updateOrCreate(['department' => 'Department of Finance and Account'], ['role' => 'HOD Finance & Account']);
        $head = $this->actor('HOD Finance & Account');
        $officer = $this->actor('User');

        $this->actingAs($head)->post(route('gap-delegates.store'), ['basic_information_ulid' => $officer->basic_information_ulid]);
        $delegate = $officer->fresh();

        $second = $this->structure('Second');
        $this->structure('First', true);

        $this->actingAs($delegate)->get(route('salary-structures'))->assertForbidden();
        $this->actingAs($delegate)->post(route('salary-structure.switch'), ['salary_structure_id' => $second->id])->assertForbidden();

        // They read the page, as the rest of Finance does.
        $this->actingAs($delegate)->get(route('salary-structure'))->assertOk()->assertDontSee('Switch to another salary structure');
    }

    public function test_the_menu_carries_the_setup_for_those_two_only(): void
    {
        $labels = fn (User $u, string $group) => array_column(
            collect(Menu::forUser($u))->firstWhere('label', $group)['children'] ?? [], 'label');

        // Under Finance/Account for both, and no longer under Administration.
        $this->assertContains('Salary Structure Setup', $labels($this->actor(), 'Finance/Account'));
        $this->assertNotContains('Salary Structure Setup', $labels($this->actor(), 'Administration'));
        $this->assertContains('Salary Structure Setup', $labels($this->actor('HOD Finance & Account'), 'Finance/Account'));
        $this->assertSame(1, count(array_keys($labels($this->actor('HOD Finance & Account'), 'Finance/Account'), 'Salary Structure Setup')));

        foreach (['Registry Officer', 'HOD GAP'] as $role) {
            $viewer = $this->actor($role);

            $this->assertNotContains('Salary Structure Setup', $labels($viewer, 'Finance/Account'));
            $this->assertNotContains('Salary Structure Setup', $labels($viewer, 'Administration'));
        }
    }

    public function test_the_finance_heads_delegate_is_not_offered_the_setup_in_the_menu(): void
    {
        Department::updateOrCreate(['department' => 'Department of Finance and Account'], ['role' => 'HOD Finance & Account']);
        $head = $this->actor('HOD Finance & Account');
        $officer = $this->actor('User');
        $this->actingAs($head)->post(route('gap-delegates.store'), ['basic_information_ulid' => $officer->basic_information_ulid]);

        $finance = collect(Menu::forUser($officer->fresh()))->firstWhere('label', 'Finance/Account');

        $this->assertNotContains('Salary Structure Setup', array_column($finance['children'], 'label'));
        $this->assertContains('Salary Structure', array_column($finance['children'], 'label'));
    }
}
