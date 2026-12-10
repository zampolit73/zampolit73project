<?php

namespace Tests\Feature;

use App\Models\CompanyResearchImport;
use App\Models\CompanyResearchImportRevision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanyResearchImportTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'user'): User
    {
        return User::query()->create([
            'username' => 'import-manager-'.$role,
            'role' => $role,
            'password' => Hash::make('sample-password'),
        ]);
    }

    private function payload(string $id = 'inn-7707083893'): array
    {
        return [
            'schema_version' => 1,
            'id' => $id,
            'company' => [
                'name' => 'Тестовая компания',
                'inn' => '7707083893',
                'website' => 'https://example.org',
                'industry' => 'IT',
                'ogrn' => '',
            ],
            'researched_at' => '2026-10-23T12:00:00Z',
            'summary' => 'Тестовый отчёт',
            'outstaff_demand' => [
                'assessment' => 'unclear',
                'explanation' => 'Подтверждений недостаточно.',
            ],
            'evidence' => [[
                'title' => 'Официальная страница',
                'url' => 'https://example.org/source',
                'finding' => 'Есть разработки.',
            ]],
            'decision_makers' => [[
                'name' => 'Директор разработки',
                'role' => 'CTO',
                'source_url' => 'https://example.org/cto',
                'public_url' => 'https://example.org/cto',
                'priority' => 1,
            ]],
            'business_contacts' => [],
            'financials' => [],
            'projects' => [],
            'tenders' => [],
            'buying_signals' => [],
            'technologies' => ['Go'],
            'sales_assessment' => [
                'grade' => 'B',
                'confidence' => 'medium',
                'rationale' => 'Нужна проверка',
            ],
        ];
    }

    private function upload(array $payload, bool $replace = false, bool $reviewed = true): array
    {
        return [
            'report_file' => UploadedFile::fake()->createWithContent(
                'company.json', json_encode($payload, JSON_UNESCAPED_UNICODE)
            ),
            'reviewed' => $reviewed ? '1' : '0',
            'replace_existing' => $replace ? '1' : '0',
        ];
    }

    public function test_guest_cannot_upload(): void
    {
        $this->post('/projects/irlix-sales/research/import', $this->upload($this->payload()))
            ->assertRedirect('/login');
        $this->assertDatabaseCount('company_research_imports', 0);
    }

    public function test_regular_manager_imports_report_into_sqlite_not_github(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post(
            '/projects/irlix-sales/research/import', $this->upload($this->payload())
        )->assertRedirect('/projects/irlix-sales/research');

        $this->assertDatabaseHas('company_research_imports', [
            'identifier' => 'inn-7707083893',
            'company_inn' => '7707083893',
            'revision' => 1,
            'imported_by' => $user->id,
        ]);
        $this->assertDatabaseHas('company_research_import_revisions', [
            'revision' => 1,
            'imported_by' => $user->id,
        ]);
        $this->assertFileDoesNotExist(base_path('data/company-reports/inn-7707083893.json'));

        $this->get('/projects/irlix-sales/research')->assertInertia(fn (Assert $page) => $page
            ->component('IrlixResearch')
            ->where('reports.0.company.name', 'Тестовая компания')
            ->where('reports.0.origin', 'sqlite')
            ->where('reports.0.imported_by_name', $user->username)
            ->where('reports.0.revision', 1)
            ->has('reports.0.decision_makers', 1)
            ->has('reports.0.history', 1)
        );
    }

    public function test_duplicate_requires_explicit_confirmation_and_revisions_are_kept(): void
    {
        $this->actingAs($this->user());
        $payload = $this->payload();
        $this->post('/projects/irlix-sales/research/import', $this->upload($payload))
            ->assertRedirect('/projects/irlix-sales/research');

        $payload['summary'] = 'Новые проверенные сведения';
        $this->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import', $this->upload($payload))
            ->assertSessionHasErrors('replace_existing');
        $this->assertDatabaseHas('company_research_imports', ['revision' => 1]);

        $this->post('/projects/irlix-sales/research/import', $this->upload($payload, true))
            ->assertRedirect('/projects/irlix-sales/research');
        $this->assertDatabaseCount('company_research_imports', 1);
        $this->assertDatabaseCount('company_research_import_revisions', 2);
        $this->assertSame(2, CompanyResearchImport::first()->revision);

        $this->post('/projects/irlix-sales/research/import', $this->upload($payload, true));
        $this->assertDatabaseCount('company_research_import_revisions', 2);
    }

    public function test_public_git_company_is_overridden_privately_without_duplicate(): void
    {
        $this->actingAs($this->user());
        $payload = $this->payload('inn-1650292810');
        $payload['company']['name'] = 'Обновлённый ХАР';
        $payload['company']['inn'] = '1650292810';

        $this->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import', $this->upload($payload))
            ->assertSessionHasErrors('replace_existing');
        $this->post('/projects/irlix-sales/research/import', $this->upload($payload, true))
            ->assertRedirect('/projects/irlix-sales/research');
        $this->get('/projects/irlix-sales/research')->assertInertia(fn (Assert $page) => $page
            ->component('IrlixResearch')
            ->where('reports.0.company.name', 'Обновлённый ХАР')
        );
        $this->assertDatabaseCount('company_research_imports', 1);
    }

    public function test_rejects_dangerous_links_without_persisting_anything(): void
    {
        $this->actingAs($this->user());
        $payload = $this->payload();
        $payload['decision_makers'][0]['source_url'] = 'javascript:alert(1)';
        $this->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import', $this->upload($payload))
            ->assertSessionHasErrors('report_file');
        $this->assertDatabaseCount('company_research_imports', 0);
    }

    public function test_rejects_unverified_confirmed_demand(): void
    {
        $this->actingAs($this->user());
        $payload = $this->payload();
        $payload['outstaff_demand']['assessment'] = 'confirmed';
        $payload['evidence'] = [];
        $this->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import', $this->upload($payload))
            ->assertSessionHasErrors('report_file');
        $this->assertDatabaseCount('company_research_imports', 0);
    }

    public function test_review_confirmation_is_required(): void
    {
        $this->actingAs($this->user())
            ->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import', $this->upload($this->payload(), false, false))
            ->assertSessionHasErrors('reviewed');
        $this->assertDatabaseCount('company_research_imports', 0);
    }

    public function test_untrusted_extra_keys_are_not_persisted(): void
    {
        $this->actingAs($this->user());
        $payload = $this->payload();
        $payload['private_api_key'] = 'should-not-be-saved';
        $this->post('/projects/irlix-sales/research/import', $this->upload($payload))
            ->assertRedirect('/projects/irlix-sales/research');
        $saved = CompanyResearchImport::firstOrFail();
        $this->assertStringNotContainsString('private_api_key', $saved->payload);
        $this->assertStringNotContainsString('should-not-be-saved', $saved->payload);
    }

    private function archive(array $documents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'irlix-zip-');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        foreach ($documents as $name => $document) {
            $zip->addFromString($name, json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $zip->close();

        return new UploadedFile($path, 'research.zip', 'application/zip', null, true);
    }

    public function test_bulk_zip_repairs_aliases_and_imports_all_companies_into_sqlite(): void
    {
        $this->actingAs($this->user());
        $first = $this->payload();
        $first['evidence'][0] = [
            'title' => 'Первичный источник',
            'source_url' => 'https://example.org/source',
            'description' => 'Подтверждённая информация',
        ];
        $first['tenders'] = [[
            'title' => 'ИТ-тендер',
            'source_url' => 'https://example.org/tender',
            'description' => 'Проверенные условия',
            'customer' => 'Тестовая компания',
        ]];
        $first['financials'] = [[
            'year' => 2025,
            'revenue_rub' => 1000000,
            'net_profit_rub' => 120000,
            'source_url' => 'https://example.org/finance',
        ]];
        $second = $this->payload('inn-7708730092');
        $second['company']['inn'] = '7708730092';
        $second['company']['name'] = 'Логистика тест';

        $response = $this->post('/projects/irlix-sales/research/import-archive', [
            'archive' => $this->archive([
                'inn-7707083893.json' => $first,
                'inn-7708730092.json' => $second,
            ]),
            'reviewed' => '1',
        ])->assertRedirect('/projects/irlix-sales/research');

        $response->assertSessionHas('research_batch_import_result.total', 2);
        $this->assertDatabaseCount('company_research_imports', 2);
        $this->assertDatabaseCount('company_research_import_revisions', 2);
        $imported = CompanyResearchImport::query()->where('company_inn', '7707083893')->firstOrFail();
        $data = json_decode($imported->payload, true);
        $this->assertSame(120000, $data['financials'][0]['profit_rub']);
        $this->assertSame('https://example.org/tender', $data['tenders'][0]['url']);
        $this->assertStringContainsString('Заказчик: Тестовая компания', $data['tenders'][0]['terms']);
        $this->assertSame('Подтверждённая информация', $data['evidence'][0]['finding']);
    }

    public function test_bulk_zip_invalid_second_report_rolls_back_entire_batch(): void
    {
        $this->actingAs($this->user());
        $first = $this->payload();
        $second = $this->payload('inn-7708730092');
        $second['company']['inn'] = '7708730092';
        $second['evidence'][0]['url'] = 'javascript:alert(1)';

        $this->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import-archive', [
                'archive' => $this->archive(['first.json' => $first, 'second.json' => $second]),
                'reviewed' => '1',
            ])
            ->assertSessionHasErrors('archive');

        $this->assertDatabaseCount('company_research_imports', 0);
        $this->assertDatabaseCount('company_research_import_revisions', 0);
    }

    public function test_bulk_zip_does_not_replace_existing_company_without_consent(): void
    {
        $this->actingAs($this->user());
        $first = $this->payload();
        $this->post('/projects/irlix-sales/research/import', $this->upload($first))
            ->assertRedirect('/projects/irlix-sales/research');

        $first['summary'] = 'Исправленное исследование';
        $this->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import-archive', [
                'archive' => $this->archive(['first.json' => $first]),
                'reviewed' => '1',
            ])
            ->assertSessionHasErrors('replace_existing');

        $this->assertSame(1, CompanyResearchImport::firstOrFail()->revision);
        $this->post('/projects/irlix-sales/research/import-archive', [
            'archive' => $this->archive(['first.json' => $first]),
            'reviewed' => '1',
            'replace_existing' => '1',
        ])->assertRedirect('/projects/irlix-sales/research');
        $this->assertSame(2, CompanyResearchImport::firstOrFail()->revision);
    }

    public function test_bulk_zip_requires_authenticated_review(): void
    {
        $this->post('/projects/irlix-sales/research/import-archive', [
            'archive' => $this->archive(['first.json' => $this->payload()]),
            'reviewed' => '1',
        ])->assertRedirect('/login');

        $this->actingAs($this->user())
            ->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import-archive', [
                'archive' => $this->archive(['first.json' => $this->payload()]),
                'reviewed' => '0',
            ])->assertSessionHasErrors('reviewed');

        $this->assertDatabaseCount('company_research_imports', 0);
    }


    private function alternativePayload(): array
    {
        return [
            'schema_version' => 'IRLIX Intelligence v1',
            'schema_compatibility' => ['status' => 'provisional'],
            'research_metadata' => ['research_date' => '2026-10-23'],
            'company_identity' => [
                'selected_entity' => [
                    'legal_name' => 'Тестовая компания',
                    'inn' => '7707083893',
                    'website' => 'https://example.org',
                    'email' => 'info@example.org',
                    'identity_sources' => ['https://example.org/legal'],
                ],
                'disambiguation' => ['note' => 'Другое юрлицо не исследовано.'],
            ],
            'commercial_profile' => [
                'core_product' => 'Test product',
                'customer_cases_publicly_named' => [['name' => 'Тест-кейс', 'case' => 'Интеграция', 'source' => 'https://example.org/project']],
            ],
            'technology_stack' => ['confirmed' => ['Go'], 'not_confirmed' => ['Kafka']],
            'demand_signals' => [
                'direct_evidence_of_buying_it_outstaffing' => ['status' => 'not_found', 'details' => 'Прямых доказательств нет.'],
                'indirect_signals' => [['signal' => 'Вакансия', 'evidence' => 'Найм', 'source' => 'https://example.org/jobs']],
            ],
            'procurement_and_vendor_entry' => ['public_it_tenders_found' => [], 'vendor_channels' => []],
            'vendors_and_partners' => ['identified_it_outstaffing_vendors' => [], 'identified_external_software_development_vendors' => []],
            'decision_makers' => [
                ['name' => 'Тестовый руководитель', 'role' => 'CEO', 'priority' => 1, 'source' => 'https://example.org/legal'],
                ['name' => null, 'role' => 'CTO', 'public_contact_route' => 'Уточнить'],
            ],
            'financials' => ['year' => 2025, 'revenue_rub' => 1000000, 'net_profit_rub' => 100000, 'source' => 'https://example.org/finance'],
            'sales_assessment' => ['outstaffing_purchase_likelihood' => 'medium', 'recommended_entry_offer' => ['QA']],
            'outreach_strategy' => ['primary_route' => 'Уточнить потребность'],
            'research_gaps' => ['Нет подтверждения закупок'],
            'sources' => [['title' => 'Реквизиты', 'url' => 'https://example.org/legal', 'type' => 'primary']],
        ];
    }

    public function test_alternative_research_can_be_repaired_and_reviewed_without_inventing_evidence(): void
    {
        $this->actingAs($this->user());
        $response = $this->postJson('/projects/irlix-sales/research/repair', $this->upload($this->alternativePayload()))
            ->assertOk()
            ->assertJsonPath('alternative', true)
            ->assertJsonPath('report.schema_version', 1)
            ->assertJsonPath('report.id', 'inn-7707083893')
            ->assertJsonPath('report.researched_at', '2026-10-23T00:00:00Z')
            ->assertJsonPath('report.outstaff_demand.assessment', 'no_evidence')
            ->assertJsonPath('report.financials.0.profit_rub', 100000)
            ->assertJsonPath('report.buying_signals.0.evidence_level', 'C')
            ->assertJsonPath('report.decision_makers.0.role_status', 'needs_verification')
            ->assertJsonCount(1, 'report.decision_makers')
            ->assertJsonPath('report.technologies.0', 'Go')
            ->assertJsonPath('report.projects.0.name', 'Тест-кейс');
        $this->assertNotEmpty($response->json('warnings'));
        $this->assertDatabaseCount('company_research_imports', 0);

        $this->post('/projects/irlix-sales/research/import', $this->upload($response->json('report')))
            ->assertRedirect('/projects/irlix-sales/research');
        $this->assertDatabaseCount('company_research_imports', 1);
    }

    public function test_raw_alternative_report_requires_review_and_cannot_bypass_via_zip(): void
    {
        $this->actingAs($this->user());
        $this->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import', $this->upload($this->alternativePayload()))
            ->assertSessionHasErrors('report_file');
        $this->from('/projects/irlix-sales/research')
            ->post('/projects/irlix-sales/research/import-archive', [
                'archive' => $this->archive(['alternative.json' => $this->alternativePayload()]),
                'reviewed' => '1',
            ])->assertSessionHasErrors('archive');
        $this->assertDatabaseCount('company_research_imports', 0);
    }

    public function test_alternative_repair_rejects_mixed_layout_and_unsafe_sources(): void
    {
        $this->actingAs($this->user());
        $payload = $this->alternativePayload();
        $payload['company'] = ['name' => 'Другая организация'];
        $this->postJson('/projects/irlix-sales/research/repair', $this->upload($payload))
            ->assertUnprocessable()->assertJsonValidationErrors('report_file');

        $payload = $this->alternativePayload();
        $payload['sources'][0]['url'] = 'javascript:alert(1)';
        $this->postJson('/projects/irlix-sales/research/repair', $this->upload($payload))
            ->assertUnprocessable()->assertJsonValidationErrors('report_file');
        $this->assertDatabaseCount('company_research_imports', 0);
    }

    public function test_analyst_kit_is_available_only_to_authenticated_users(): void
    {
        $url = '/projects/irlix-sales/research/analyst-kit';
        $this->get($url)->assertRedirect('/login');
        $response = $this->actingAs($this->user())->get($url)
            ->assertOk()->assertDownload('IRLIX-Analyst-Kit-v1.zip');
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive();
        try {
            $this->assertTrue($zip->open($path));
            $this->assertSame(3, $zip->numFiles);
            $this->assertNotFalse($zip->getFromName('IRLIX_ANALYST_EXPORT_PROMPT.md'));
            $schema = json_decode($zip->getFromName('IRLIX_COMPANY_REPORT_SCHEMA.json'), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(1, $schema['properties']['schema_version']['const']);
            $this->assertNotFalse($zip->getFromName('IRLIX_COMPANY_REPORT_EXAMPLE.json'));
            $zip->close();
        } finally {
            @unlink($path);
        }
    }

}
