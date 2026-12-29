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

    public function test_the_page_shows_the_scales_of_the_active_structure_and_not_the_others(): void
    {
        $this->structure('Active', true, [[8, 1, 500000], [8, 2, 520000.50], [10, 1, 800000]]);
        $this->structure('Dormant', false, [[3, 1, 123456]]);

        $response = $this->actingAs($this->actor())->get(route('salary-structure'))->assertOk()
            ->assertSee('Salary Scales')
            ->assertSee('GL 08')->assertSee('GL 10')->assertDontSee('GL 03')
            ->assertSee('Step 1')->assertSee('Step 2')
            ->assertSee('500,000')->assertSee('520,000.50')->assertSee('800,000')
            ->assertDontSee('123,456');

        $this->assertSame([8, 10], array_keys($response->viewData('grid')));
        $this->assertSame([1, 2], $response->viewData('steps'));
    }

    public function test_the_scales_are_for_everyone_who_has_the_page_not_just_those_who_switch(): void
    {
        $this->structure('Active', true);

        foreach (['Registry Officer', 'HOD Finance & Account'] as $role) {
            $this->actingAs($this->actor($role))->get(route('salary-structure'))
                ->assertOk()->assertSee('Salary Scales')->assertSee('GL 08');
        }
    }

    public function test_the_scales_follow_a_switch(): void
    {
        $this->structure('First', true, [[8, 1, 500000]]);
        $second = $this->structure('Second', false, [[5, 1, 123456]]);
        $admin = $this->actor();

        $this->actingAs($admin)->post(route('salary-structure.switch'), ['salary_structure_id' => $second->id]);

        $this->actingAs($admin)->get(route('salary-structure'))
            ->assertSee('GL 05')->assertSee('123,456')->assertDontSee('GL 08');
    }

    public function test_the_scales_table_holds_its_header_inside_a_box_below_the_navigation_bar(): void
    {
        $this->structure('Active', true);

        $html = $this->actingAs($this->actor())->get(route('salary-structure'))->getContent();

        $this->assertStringContainsString('class="isolate max-h-[75vh] overflow-auto', $html);
        $this->assertStringContainsString('sticky left-0 top-0 z-20', $html);
    }

    public function test_with_no_scales_filled_in_the_page_says_so_and_with_no_structure_there_is_no_scales_card(): void
    {
        $this->structure('Bare', true, []);
        $this->actingAs($this->actor())->get(route('salary-structure'))
            ->assertSee('Salary Scales')->assertSee('This salary structure has no scales yet');

        SalaryStructure::query()->delete();
        $this->actingAs($this->actor())->get(route('salary-structure'))->assertDontSee('Salary Scales');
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

    public function test_grade_level_11_is_not_in_the_template_and_is_not_accepted(): void
    {
        $admin = $this->actor();

        // Absent from the add form, the edit form, and nothing else is dropped.
        $add = $this->actingAs($admin)->get(route('salary-structures'))->getContent();
        $this->assertStringNotContainsString('name="amounts[11][1]"', $add);
        $this->assertStringNotContainsString('GL 11', $add);
        $this->assertStringContainsString('name="amounts[10][1]"', $add);
        $this->assertStringContainsString('name="amounts[12][1]"', $add);

        $structure = $this->structure('Editable', true);
        $edit = $this->actingAs($admin)->get(route('salary-structures.edit', $structure->id))->getContent();
        $this->assertStringNotContainsString('name="amounts[11][1]"', $edit);
        $this->assertSame(16, substr_count($edit, 'sticky left-0 z-10'));

        // A hand-made request for it is ignored rather than saved.
        $this->add($admin, ['amounts' => [10 => [1 => '800000'], 11 => [1 => '900000']]]);
        $this->assertSame([10], SalaryStructure::where('name', 'CONPSS 2026')->first()->scales()->pluck('grade_level')->unique()->all());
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

    /* ---------------------------------------------------------------- editing */

    private function update(User $viewer, SalaryStructure $structure, array $overrides = [])
    {
        return $this->actingAs($viewer)->post(route('salary-structures.update', $structure->id), array_merge([
            'name' => $structure->name,
            'effective_from' => '2026-01-01',
            'amounts' => [8 => [1 => '500000', 2 => '520000'], 10 => [1 => '800000']],
        ], $overrides));
    }

    public function test_every_structure_has_an_edit_link(): void
    {
        $structure = $this->structure('Editable', true);

        $this->actingAs($this->actor())->get(route('salary-structures'))
            ->assertSee(route('salary-structures.edit', $structure->id));
    }

    public function test_the_edit_page_is_filled_in_with_what_is_saved(): void
    {
        $structure = $this->structure('Editable', true);
        $structure->update(['description' => 'Original notes.']);

        $html = $this->actingAs($this->actor())->get(route('salary-structures.edit', $structure->id))
            ->assertOk()
            ->assertSee('Edit Editable')
            ->assertSee('Original notes.')
            ->assertSee('This is the current salary structure')
            ->getContent();

        $this->assertStringContainsString('2026-01-01', $html);
        $this->assertMatchesRegularExpression('/name="amounts\[8\]\[1\]"\s+value="500000\.00"/', $html);
        $this->assertMatchesRegularExpression('/name="amounts\[10\]\[1\]"\s+value="800000\.00"/', $html);
        // A cell that was never filled in stays empty.
        $this->assertMatchesRegularExpression('/name="amounts\[9\]\[1\]"\s+value=""/', $html);
    }

    public function test_changes_are_saved_and_the_grid_replaces_the_old_scale(): void
    {
        $structure = $this->structure('Editable', true);

        $this->update($this->actor(), $structure, [
            'name' => 'Editable (revised)',
            'effective_from' => '2027-01-01',
            'description' => 'Revised.',
            // 8/1 changed, 8/2 removed (blank), 10/1 untouched, 12/3 added.
            'amounts' => [8 => [1 => '550000', 2 => ''], 10 => [1 => '800000'], 12 => [3 => '900000']],
        ])->assertRedirect(route('salary-structures'))->assertSessionHas('status');

        $fresh = $structure->fresh();
        $this->assertSame('Editable (revised)', $fresh->name);
        $this->assertSame('2027-01-01', $fresh->effective_from->toDateString());
        $this->assertSame('Revised.', $fresh->description);

        $cells = $fresh->scales()->orderBy('grade_level')->orderBy('step')->get()
            ->mapWithKeys(fn ($s) => ["{$s->grade_level}/{$s->step}" => (float) $s->annual_basic])->all();

        $this->assertSame(['8/1' => 550000.0, '10/1' => 800000.0, '12/3' => 900000.0], $cells);
    }

    public function test_editing_keeps_it_current_and_does_not_duplicate_it(): void
    {
        $current = $this->structure('Current', true);
        $other = $this->structure('Other');

        $this->update($this->actor(), $current, ['description' => 'Tweaked.']);

        $this->assertTrue($current->fresh()->is_current);
        $this->assertFalse($other->fresh()->is_current);
        $this->assertSame(2, SalaryStructure::count());
    }

    public function test_the_card_shows_an_edit_straight_away(): void
    {
        $structure = $this->structure('Current', true);

        $this->update($this->actor(), $structure, ['amounts' => [5 => [1 => '123456']]]);

        $this->actingAs($this->actor())->get(route('salary-structure'))
            ->assertSee('GL 05')->assertSee('₦123,456.00');
    }

    public function test_an_edit_is_validated_and_keeps_its_own_name_allowed(): void
    {
        $structure = $this->structure('Mine');
        $this->structure('Taken');
        $admin = $this->actor();

        // Saving under its own name is fine; someone else's is not.
        $this->update($admin, $structure)->assertSessionHasNoErrors();
        $this->update($admin, $structure, ['name' => 'Taken'])->assertSessionHasErrors('name');
        $this->update($admin, $structure, ['name' => ''])->assertSessionHasErrors('name');
        $this->update($admin, $structure, ['effective_from' => ''])->assertSessionHasErrors('effective_from');
        $this->update($admin, $structure, ['amounts' => [8 => [1 => '-1']]])->assertSessionHasErrors('amounts.8.1');
        $this->update($admin, $structure, ['amounts' => [8 => [1 => '']]])->assertSessionHasErrors('amounts');

        // Nothing above changed what was saved.
        $this->assertSame('Mine', $structure->fresh()->name);
        $this->assertSame(3, $structure->fresh()->scales()->count());
    }

    public function test_the_head_of_finance_edits_too_and_nobody_else_does(): void
    {
        $structure = $this->structure('Kept');

        $this->update($this->actor('HOD Finance & Account'), $structure, ['description' => 'By the head.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('By the head.', $structure->fresh()->description);

        foreach (['HOD GAP', 'Registry Officer', 'HOD ICT', 'Commissioner', 'User'] as $role) {
            $viewer = $this->actor($role);

            $this->actingAs($viewer)->get(route('salary-structures.edit', $structure->id))->assertForbidden();
            $this->update($viewer, $structure, ['description' => "By {$role}."])->assertForbidden();
        }

        $this->assertSame('By the head.', $structure->fresh()->description);
    }

    /* --------------------------------------------------------- viewing scales */

    public function test_each_structure_has_a_view_scales_link(): void
    {
        $structure = $this->structure('Viewable', true);

        $this->actingAs($this->actor())->get(route('salary-structures'))
            ->assertSee('View Scales')->assertSee(route('salary-structures.show', $structure->id));
    }

    public function test_the_scales_page_lays_out_the_grid_with_only_the_rows_and_steps_that_carry_something(): void
    {
        $structure = $this->structure('Viewable', true, [[8, 1, 500000], [8, 2, 520000.50], [10, 1, 800000]]);

        $response = $this->actingAs($this->actor())->get(route('salary-structures.show', $structure->id))->assertOk()
            ->assertSee('Viewable')->assertSee('GL 08')->assertSee('GL 10')->assertDontSee('GL 09')
            ->assertSee('Step 1')->assertSee('Step 2')->assertDontSee('Step 3')
            ->assertSee('500,000')->assertSee('520,000.50')->assertSee('800,000');

        $this->assertSame([1, 2], $response->viewData('steps'));
        $this->assertSame([8, 10], array_keys($response->viewData('grid')));
    }

    public function test_it_has_a_print_button_set_to_a4_landscape_without_the_dashboards_furniture(): void
    {
        $structure = $this->structure('Printable', true);

        $html = $this->actingAs($this->actor())->get(route('salary-structures.show', $structure->id))->getContent();

        $this->assertStringContainsString('onclick="window.print()"', $html);
        $this->assertStringContainsString('@page { size: A4 landscape;', $html);
        // The controls and the app footer are marked out of print.
        $this->assertStringContainsString('class="no-print mb-4', $html);
        $this->assertStringContainsString('div.w-64, div.h-16.bg-base-100, .no-print { display: none !important; }', $html);
    }

    public function test_the_foot_of_the_sheet_carries_the_heads_name_and_a_signature_line(): void
    {
        $head = User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create([
                'surname' => 'Agbor', 'firstname' => 'Patience', 'othernames' => '',
            ])->ulid,
            'role' => 'HOD Finance & Account',
        ]);
        $structure = $this->structure('Signed', true);

        $html = $this->actingAs($this->actor())->get(route('salary-structures.show', $structure->id))->assertOk()
            ->assertSee('Patience Agbor')->assertSee('HOD Finance & Account')->assertSee('Signature')->assertSee('Date')
            ->getContent();

        // The signature block comes after the table, at the bottom of the sheet.
        $this->assertGreaterThan(strpos($html, '</table>'), strpos($html, 'Patience Agbor'));
        $this->assertStringContainsString('class="signature', $html);
        $this->assertNotNull($head);
    }

    public function test_with_no_head_on_record_the_name_is_left_as_a_blank_to_write_in(): void
    {
        $structure = $this->structure('Unsigned', true);

        $this->actingAs($this->actor())->get(route('salary-structures.show', $structure->id))
            ->assertOk()->assertSee('HOD Finance & Account')->assertSee('………');
    }

    public function test_a_deactivated_head_is_not_the_one_named(): void
    {
        User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create(['surname' => 'Retired', 'firstname' => 'Former'])->ulid,
            'role' => 'HOD Finance & Account', 'is_active' => 0,
        ]);

        $this->actingAs($this->actor())->get(route('salary-structures.show', $this->structure('S', true)->id))
            ->assertDontSee('Former Retired');
    }

    public function test_a_structure_with_no_scales_says_so(): void
    {
        $structure = $this->structure('Empty', true, []);

        $this->actingAs($this->actor())->get(route('salary-structures.show', $structure->id))
            ->assertOk()->assertSee('This salary structure has no scales yet');
    }

    public function test_the_head_of_finance_views_scales_too_and_nobody_else_does(): void
    {
        $structure = $this->structure('Guarded', true);

        $this->actingAs($this->actor('HOD Finance & Account'))
            ->get(route('salary-structures.show', $structure->id))->assertOk();

        foreach (['HOD GAP', 'Registry Officer', 'HOD ICT', 'Commissioner', 'User'] as $role) {
            $this->actingAs($this->actor($role))
                ->get(route('salary-structures.show', $structure->id))->assertForbidden();
        }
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
