<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\User;
use App\Services\BallotDefinitionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ElectionReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_report_downloads_with_published_figures_and_no_voter_details(): void
    {
        [$voters] = $this->createClosedElection();

        $response = $this->actingAsAdmin('election_admin')->get('/admin/results/report.pdf')->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('ARD-UUTH_Election_2026_Results.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);

        $text = $this->pdfText($pdf);
        foreach (['Election information', 'Contested positions', 'Single-candidate approval positions', 'President', 'General Secretary', 'Dr. Emem Okon', 'Winner', 'Approved', '66.67%', 'Page 1 of'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        foreach ($voters as $voter) {
            $this->assertStringNotContainsString($voter->email, $text);
            $this->assertStringNotContainsString($voter->member_id, $text);
        }
    }

    public function test_excel_report_is_a_valid_workbook_matching_published_results(): void
    {
        $this->createClosedElection();

        $response = $this->actingAsAdmin('support_admin')->get('/admin/results/report.xlsx')->assertOk();
        $this->assertStringContainsString('ARD-UUTH_Election_2026_Results.xlsx', (string) $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'results').'.xlsx';
        file_put_contents($path, $response->getContent());
        $workbook = IOFactory::load($path);
        unlink($path);

        $this->assertSame(['Election Summary', 'Contested Positions', 'Approval Positions', 'Reconciliation'], $workbook->getSheetNames());
        $summary = $workbook->getSheetByName('Election Summary');
        $this->assertSame(3, $summary->getCell('B9')->getValue());
        $this->assertEqualsWithDelta(1.0, $summary->getCell('B11')->getValue(), 0.0001);

        $contested = $workbook->getSheetByName('Contested Positions');
        $this->assertSame(['President', 'Dr. Emem Okon', 'Internal Medicine', 2], [
            $contested->getCell('A2')->getValue(),
            $contested->getCell('B2')->getValue(),
            $contested->getCell('C2')->getValue(),
            $contested->getCell('D2')->getValue(),
        ]);
        $this->assertSame('Winner', $contested->getCell('H2')->getValue());
        $this->assertSame('A1:H3', $contested->getAutoFilter()->getRange());

        $approval = $workbook->getSheetByName('Approval Positions');
        $this->assertSame([2, 1, 3, 0], [
            $approval->getCell('D2')->getValue(),
            $approval->getCell('E2')->getValue(),
            $approval->getCell('H2')->getValue(),
            $approval->getCell('I2')->getValue(),
        ]);
        $this->assertSame('=Formula Injection Attempt', $approval->getCell('B2')->getValue());
        $this->assertFalse($approval->getCell('B2')->isFormula());
        $this->assertSame('Approved', $approval->getCell('K2')->getValue());

        $reconciliation = $workbook->getSheetByName('Reconciliation');
        $this->assertSame(['Reconciled', 'Reconciled'], [$reconciliation->getCell('G2')->getValue(), $reconciliation->getCell('G3')->getValue()]);
    }

    public function test_reports_are_unavailable_before_results_are_published(): void
    {
        $this->createClosedElection(closed: false);

        $this->actingAsAdmin('super_admin')->get('/admin/results/report.pdf')->assertForbidden();
        $this->actingAsAdmin('super_admin')->get('/admin/results/report.xlsx')->assertForbidden();
    }

    public function test_reports_require_an_authenticated_administrator(): void
    {
        [$voters] = $this->createClosedElection();

        $this->get('/admin/results/report.pdf')->assertRedirect('/admin/login');
        $this->actingAs($voters[0])->get('/admin/results/report.xlsx')->assertRedirect('/admin/login');
    }

    public function test_report_downloads_by_regular_admins_are_audited(): void
    {
        $this->createClosedElection();

        $this->actingAsAdmin('election_admin')->get('/admin/results/report.pdf')->assertOk();

        $this->assertDatabaseHas('audit_events', ['action' => 'Results PDF report downloaded']);
    }

    /**
     * @return array{0: list<User>}
     */
    private function createClosedElection(bool $closed = true): array
    {
        $opensAt = CarbonImmutable::now('UTC')->subHours(2);
        $election = Election::query()->create([
            'id' => (string) Str::uuid(),
            'title' => 'ARD-UUTH Election 2026',
            'year' => 2026,
            'opens_at' => $opensAt,
            'closes_at' => $opensAt->addHours(4),
            'timezone' => 'Africa/Lagos',
            'ballot_version' => 'test-v2',
            'lifecycle' => 'open',
            'suspended' => false,
            'approval_rule' => 'majority_of_valid_votes',
            'approval_rule_confirmed_at' => $opensAt->subDay(),
        ]);
        $president = $this->createPosition($election, 'President', 1, [['Dr. Emem Okon', 'Internal Medicine'], ['Dr. Uduak Ekanem', 'Paediatrics']]);
        $secretary = $this->createPosition($election, 'General Secretary', 2, [['=Formula injection attempt', 'Obstetrics & Gynaecology']]);
        [$okon, $ekanem] = $president->candidates()->orderBy('display_order')->get();
        $definition = app(BallotDefinitionService::class)->freezeForVoting($election);

        $ballots = [
            [$president->id => ['type' => 'candidate', 'candidate' => $okon->id], $secretary->id => ['type' => 'approval', 'candidate' => $secretary->candidates()->value('id'), 'answer' => 'yes']],
            [$president->id => ['type' => 'candidate', 'candidate' => $okon->id], $secretary->id => ['type' => 'approval', 'candidate' => $secretary->candidates()->value('id'), 'answer' => 'yes']],
            [$president->id => ['type' => 'candidate', 'candidate' => $ekanem->id], $secretary->id => ['type' => 'approval', 'candidate' => $secretary->candidates()->value('id'), 'answer' => 'no']],
        ];
        $voters = [];
        foreach ($ballots as $responses) {
            $voter = User::factory()->create(['member_id' => 'ARD-RPT-'.Str::upper(Str::random(6)), 'role' => 'voter']);
            $voters[] = $voter;
            $election->electorEntries()->create(['id' => (string) Str::uuid(), 'user_id' => $voter->id, 'member_id' => $voter->member_id, 'eligible' => true]);
            $election->participations()->create(['id' => (string) Str::uuid(), 'user_id' => $voter->id, 'acknowledgement' => (string) Str::uuid(), 'status' => 'submitted', 'submitted_at' => now()]);
            $election->ballotEnvelopes()->create([
                'id' => (string) Str::uuid(),
                'ballot_version' => $election->ballot_version,
                'ciphertext' => Crypt::encryptString(json_encode(['format' => 2, 'definition' => $definition['fingerprint'], 'responses' => $responses], JSON_THROW_ON_ERROR)),
                'key_version' => 1,
                'created_at' => now(),
            ]);
        }

        if ($closed) {
            $this->travelTo($election->closes_at->addMinute());
        }

        return [$voters];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $candidates
     */
    private function createPosition(Election $election, string $name, int $order, array $candidates): Position
    {
        $position = Position::query()->create(['id' => (string) Str::uuid(), 'election_id' => $election->id, 'name' => $name, 'display_order' => $order]);
        foreach ($candidates as $index => [$candidateName, $specialty]) {
            Candidate::query()->create([
                'id' => (string) Str::uuid(),
                'position_id' => $position->id,
                'name' => $candidateName,
                'specialty' => $specialty,
                'display_order' => $index + 1,
                'verified' => true,
            ]);
        }

        return $position;
    }

    private function actingAsAdmin(string $role): self
    {
        $admin = Admin::query()->create([
            'name' => Str::headline($role),
            'username' => Str::slug($role).'-'.Str::lower(Str::random(5)),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => 'long-enough-admin-password',
            'role' => $role,
            'status' => 'active',
            'must_change_password' => false,
            'two_factor_confirmed_at' => now(),
        ]);

        return $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true]);
    }

    /**
     * Decompress every content stream and return the text drawn with Tj.
     */
    private function pdfText(string $pdf): string
    {
        preg_match_all('/<< \/Filter \/FlateDecode \/Length (\d+) >>\nstream\n/', $pdf, $matches, PREG_OFFSET_CAPTURE);
        $text = '';
        foreach ($matches[0] as $index => [$header, $offset]) {
            $content = @gzuncompress(substr($pdf, $offset + strlen($header), (int) $matches[1][$index][0]));
            preg_match_all('/\((.*?)\) Tj/', (string) $content, $strings);
            $text .= implode("\n", array_map(fn (string $value): string => stripslashes($value), $strings[1]))."\n";
        }

        return (string) iconv('Windows-1252', 'UTF-8', $text);
    }
}
