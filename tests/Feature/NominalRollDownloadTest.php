<?php

namespace Tests\Feature;

use App\Models\BasicInformation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Registry's Nominal Roll can be downloaded as Excel or PDF.
 */
class NominalRollDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role = 'Administrator'): User
    {
        return User::factory()->create([
            'basic_information_ulid' => BasicInformation::factory()->create()->ulid,
            'role' => $role,
        ]);
    }

    public function test_the_page_offers_both_downloads_beside_print(): void
    {
        $this->actingAs($this->actor())->get(route('nominal-roll'))
            ->assertOk()
            ->assertSee('Download')
            ->assertSee('Excel (.xlsx)')
            ->assertSee('PDF (.pdf)')
            ->assertSee('Print');
    }

    public function test_excel_downloads_as_a_spreadsheet(): void
    {
        $response = $this->actingAs($this->actor())->get(route('nominal-roll.export', ['format' => 'xlsx']));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('nominal-roll', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.xlsx', $response->headers->get('Content-Disposition'));
    }

    public function test_pdf_downloads_as_a_pdf(): void
    {
        $response = $this->actingAs($this->actor())->get(route('nominal-roll.export', ['format' => 'pdf']));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_the_download_carries_the_search_and_every_match(): void
    {
        BasicInformation::factory()->count(3)->create(['department' => 'Department of Needle Studies']);
        BasicInformation::factory()->create(['department' => 'Department of Hay']);

        $response = $this->actingAs($this->actor())
            ->get(route('nominal-roll.export', ['format' => 'xlsx', 'q' => 'Needle']));

        $path = tempnam(sys_get_temp_dir(), 'roll') . '.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();

        // Headings plus the three matches, and none of the others.
        $this->assertSame(4, $sheet->getHighestRow());
        $this->assertSame('File / Computer No.', $sheet->getCell('B1')->getValue());
        @unlink($path);
    }

    public function test_qualifications_share_one_column_on_the_page_and_in_the_download(): void
    {
        $staff = BasicInformation::factory()->create(['department' => 'Department of Needle Studies']);

        \App\Models\EduProgress::create([
            'basic_information_ulid' => $staff->ulid,
            'educational_record' => [
                ['institution_type' => 'Tertiary', 'qualification' => 'B.Sc. Accounting',
                 'institution_name' => 'University of Calabar', 'year_obtained' => '2012'],
                ['institution_type' => 'Professional', 'qualification' => 'ICAN',
                 'institution_name' => 'ICAN', 'year_obtained' => '2015'],
            ],
        ]);

        $expected = 'B.Sc. Accounting (University of Calabar, 2012); ICAN (ICAN, 2015)';
        $this->assertSame($expected, $staff->fresh()->qualifications_summary);

        $this->actingAs($this->actor())->get(route('nominal-roll', ['q' => 'Needle']))
            ->assertSee('Educational/Professional Qualifications')
            ->assertSee($expected);

        $response = $this->actingAs($this->actor())
            ->get(route('nominal-roll.export', ['format' => 'xlsx', 'q' => 'Needle']));
        $path = tempnam(sys_get_temp_dir(), 'roll') . '.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();

        // Straight after GL / Step (column I).
        $this->assertSame('GL / Step', $sheet->getCell('I1')->getValue());
        $this->assertSame('Educational/Professional Qualifications', $sheet->getCell('J1')->getValue());
        $this->assertSame($expected, $sheet->getCell('J2')->getValue());
        @unlink($path);
    }

    public function test_an_officer_with_none_on_record_reads_blank_not_an_error(): void
    {
        $staff = BasicInformation::factory()->create();

        $this->assertSame('', $staff->qualifications_summary);
    }

    public function test_a_staff_account_cannot_download_it(): void
    {
        $this->actingAs($this->actor('User'))->get(route('nominal-roll.export'))->assertForbidden();
    }
}
