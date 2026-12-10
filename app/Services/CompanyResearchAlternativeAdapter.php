<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/**
 * Explicit adapter for the known alternative ChatGPT research layout.
 * No AI inference, network requests, or storage of the original document.
 */
final class CompanyResearchAlternativeAdapter
{
    public static function matches(array $doc): bool
    {
        return array_key_exists('company_identity', $doc)
            && array_key_exists('research_metadata', $doc);
    }

    public function convert(array $doc, array &$changes, array &$warnings): array
    {
        if (!in_array($doc['schema_version'] ?? null, ['IRLIX Intelligence v1', 1, '1'], true)) {
            $this->fail('schema_version: неизвестная версия альтернативного отчёта.');
        }
        foreach (['id', 'company', 'researched_at', 'outstaff_demand', 'evidence', 'technologies',
            'buying_signals', 'procurement', 'sales_plan'] as $key) {
            if (array_key_exists($key, $doc)) {
                $this->fail("report.$key: смешаны две структуры. Проверь исходный файл вручную.");
            }
        }

        $entity = $this->object($doc['company_identity']['selected_entity'] ?? null, 'company_identity.selected_entity');
        $metadata = $this->object($doc['research_metadata'], 'research_metadata');
        $inn = $entity['inn'] ?? null;
        $name = $entity['legal_name'] ?? null;
        if (!is_string($inn) || !preg_match('/^\d{10}(\d{2})?$/D', $inn)
            || !is_string($name) || trim($name) === '') {
            $this->fail('company_identity.selected_entity: нужны точное название юрлица и ИНН (10 или 12 цифр).');
        }
        $date = $metadata['research_date'] ?? null;
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            $this->fail('research_metadata.research_date: нужна дата YYYY-MM-DD.');
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        if (!checkdate($m, $d, $y)) {
            $this->fail('research_metadata.research_date: некорректная дата.');
        }
        $warnings[] = 'Дата исследования не содержит времени: использована граница указанной даты 00:00:00 UTC, точное время неизвестно.';
        $warnings[] = 'Альтернативный формат: сверяй исходный файл и результат. Служебные метаданные, дополнительные поля и исходные формулировки могут не попасть в карточку. Исходник не сохраняется сервером.';
        $changes[] = 'Распознана структура company_identity / research_metadata; преобразована в IRLIX Intelligence v1.';

        $profile = $this->object($doc['commercial_profile'] ?? [], 'commercial_profile');
        $stack = $this->object($doc['technology_stack'] ?? [], 'technology_stack');
        $demand = $this->object($doc['demand_signals'] ?? [], 'demand_signals');
        $procurement = $this->object($doc['procurement_and_vendor_entry'] ?? [], 'procurement_and_vendor_entry');
        $sales = $this->object($doc['sales_assessment'] ?? [], 'sales_assessment');
        $outreach = $this->object($doc['outreach_strategy'] ?? [], 'outreach_strategy');
        $vendors = $this->object($doc['vendors_and_partners'] ?? [], 'vendors_and_partners');
        $direct = $this->object($demand['direct_evidence_of_buying_it_outstaffing'] ?? [], 'demand_signals.direct_evidence_of_buying_it_outstaffing');
        // Do not infer a confirmed purchase or grade from an incompatible confidence vocabulary.
        $assessment = ($direct['status'] ?? null) === 'not_found' ? 'no_evidence' : 'unclear';
        $warnings[] = 'Коммерческая оценка: выставлены консервативные C / low; косвенные сигналы не доказывают закупку аутстаффинга. Исходные оценки перенесены в обоснование.';

        $identitySources = $this->list($entity['identity_sources'] ?? [], 'identity_sources');
        $source = $identitySources[0] ?? null;
        $evidence = [];
        foreach ($this->list($doc['sources'] ?? [], 'sources') as $i => $row) {
            $row = $this->object($row, "sources[$i]");
            $evidence[] = [
                'title' => $row['title'] ?? '',
                'url' => $row['url'] ?? null,
                'finding' => $this->join([$row['title'] ?? '', isset($row['type']) && is_string($row['type']) ? 'Тип источника: '.$row['type'] : '']),
            ];
        }
        foreach ($identitySources as $url) {
            if (!in_array($url, array_column($evidence, 'url'), true)) {
                $evidence[] = ['title' => 'Реквизиты юрлица', 'url' => $url, 'finding' => 'Источник идентификации из исходного отчёта.'];
            }
        }
        if (isset($stack['architecture_source']) && !in_array($stack['architecture_source'], array_column($evidence, 'url'), true)) {
            $evidence[] = ['title' => 'Описание архитектуры', 'url' => $stack['architecture_source'], 'finding' => 'Источник сведений о стеке из исходного отчёта.'];
        }

        $signals = [];
        foreach ($this->list($demand['indirect_signals'] ?? [], 'demand_signals.indirect_signals') as $i => $row) {
            $row = $this->object($row, "indirect_signals[$i]");
            $signals[] = ['signal' => $row['signal'] ?? '', 'evidence_level' => 'C',
                'details' => $this->join([$row['evidence'] ?? '', $row['commercial_implication'] ?? '', $row['confidence'] ?? '']),
                'source_url' => $row['source'] ?? null];
        }
        $projects = [];
        foreach ($this->list($profile['customer_cases_publicly_named'] ?? [], 'customer_cases_publicly_named') as $i => $row) {
            $row = $this->object($row, "customer_cases_publicly_named[$i]");
            $projects[] = ['name' => $row['name'] ?? '', 'details' => $row['case'] ?? '', 'source_url' => $row['source'] ?? null];
        }

        $questions = $this->list($doc['research_gaps'] ?? [], 'research_gaps');
        $questions = array_merge($questions, $this->list($sales['qualification_questions'] ?? [], 'qualification_questions'));
        $unknownStack = $this->list($stack['not_confirmed'] ?? [], 'technology_stack.not_confirmed');
        if ($unknownStack) {
            $questions[] = 'Не подтверждён стек: '.$this->join($unknownStack);
        }
        $contacts = [];
        foreach ($this->list($doc['decision_makers'] ?? [], 'decision_makers') as $i => $row) {
            $row = $this->object($row, "decision_makers[$i]");
            if (empty($row['name'])) {
                $questions[] = $this->join([$row['role'] ?? '', $row['public_contact_route'] ?? '']);
                $warnings[] = "decision_makers[$i]: без имени; перенесено в открытые вопросы, не выдумываем ЛПР.";
                continue;
            }
            $contacts[] = ['name' => $row['name'], 'role' => $row['role'] ?? '',
                'priority' => $row['priority'] ?? 3, 'role_status' => 'needs_verification',
                'responsibility' => $this->join([$row['decision_role'] ?? '', $row['confidence'] ?? '']),
                'outreach_angle' => $row['public_contact_route'] ?? '', 'source_url' => $row['source'] ?? null];
        }
        $channels = [];
        if (!empty($entity['email']) || !empty($entity['phone'])) {
            $channels[] = ['department' => 'Общий корпоративный контакт', 'work_email' => $entity['email'] ?? null,
                'work_phone' => $entity['phone'] ?? null, 'purpose' => 'Маршрутизация запроса', 'source_url' => $source];
        }
        $routes = [];
        foreach ($this->list($procurement['vendor_channels'] ?? [], 'vendor_channels') as $i => $row) {
            $row = $this->object($row, "vendor_channels[$i]");
            $routes[] = $this->join([$row['channel'] ?? '', $row['status'] ?? '', $row['qualification'] ?? '', $row['url'] ?? '']);
            if (!empty($row['email']) || !empty($row['phone'])) {
                $channels[] = ['department' => $row['channel'] ?? '', 'work_email' => $row['email'] ?? null,
                    'work_phone' => $row['phone'] ?? null, 'source_url' => $row['url'] ?? null];
            }
        }

        $finance = [];
        if (!empty($doc['financials'])) {
            $row = $this->object($doc['financials'], 'financials');
            $finance[] = ['year' => $row['year'] ?? null, 'revenue_rub' => $row['revenue_rub'] ?? null,
                'profit_rub' => $row['net_profit_rub'] ?? null, 'source_url' => $row['source'] ?? null];
            $warnings[] = 'financials: дополнительные показатели (динамика, численность, оговорки) сверяй с исходником.';
        }
        $tenders = $this->list($procurement['public_it_tenders_found'] ?? [], 'public_it_tenders_found');
        if ($tenders) {
            $this->fail('public_it_tenders_found: непустой альтернативный раздел закупок требует ручного сопоставления.');
        }
        foreach (['identified_it_outstaffing_vendors','identified_external_software_development_vendors'] as $key) {
            if ($this->list($vendors[$key] ?? [], $key)) {
                $this->fail("$key: непустой альтернативный раздел подрядчиков требует ручного сопоставления.");
            }
        }

        $plan = [];
        foreach (['primary_route', 'secondary_route', 'partner_route'] as $key) {
            if (!empty($outreach[$key])) {
                $plan[] = ['step' => count($plan)+1, 'action' => $outreach[$key], 'target' => ''];
            }
        }
        $offers = $this->list($sales['recommended_entry_offer'] ?? [], 'recommended_entry_offer');
        return [
            'schema_version' => 1, 'id' => 'inn-'.$inn, 'researched_at' => $date.'T00:00:00Z',
            'company' => ['name' => $name, 'inn' => $inn, 'ogrn' => $entity['ogrn'] ?? '',
                'website' => $entity['website'] ?? null, 'industry' => $profile['core_product'] ?? ''],
            'summary' => $this->join([$profile['product_description'] ?? '', $direct['details'] ?? '',
                $procurement['public_it_procurement_status'] ?? '', $vendors['note'] ?? '']),
            'outstaff_demand' => ['assessment' => $assessment, 'explanation' => $direct['details'] ?? 'Прямые доказательства требуют ручной проверки.'],
            'evidence' => $evidence, 'buying_signals' => $signals, 'projects' => $projects,
            'decision_makers' => $contacts, 'business_contacts' => $channels, 'financials' => $finance,
            'technologies' => $this->list($stack['confirmed'] ?? [], 'technology_stack.confirmed'),
            'legal_profile' => ['contracting_entity' => $name, 'source_url' => $source,
                'description' => $this->join([$entity['address'] ?? '', $entity['kpp'] ?? '',
                    $doc['company_identity']['disambiguation']['note'] ?? '', $this->join($this->list($profile['business_model'] ?? [], 'business_model'))])],
            'contractors' => [], 'tenders' => [],
            'procurement' => ['route' => $this->join($routes), 'unknowns' => [$procurement['public_it_procurement_status'] ?? '']],
            'sales_assessment' => ['grade' => 'C', 'confidence' => 'low',
                'rationale' => $this->join([$sales['outstaffing_purchase_likelihood'] ?? '', $sales['custom_development_purchase_likelihood'] ?? '',
                    $sales['evidence_strength'] ?? '', $sales['lead_temperature'] ?? '']),
                'opportunities' => $offers],
            'sales_plan' => $plan, 'crm_summary' => ['next_action' => $outreach['primary_route'] ?? ''],
            'recommendation' => $this->join([$this->join($offers), $sales['recommended_pilot'] ?? '', $outreach['message_angle'] ?? '',
                $outreach['first_email_subject'] ?? '', $outreach['first_email_body'] ?? '']),
            'open_questions' => array_values(array_unique(array_filter($questions, 'is_string'))),
        ];
    }

    private function object(mixed $value, string $path): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            $this->fail("$path: ожидается объект.");
        }
        return $value;
    }

    private function list(mixed $value, string $path): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->fail("$path: ожидается массив.");
        }
        return $value;
    }

    private function join(array $parts): string
    {
        return implode("\n", array_filter($parts, fn ($part) => is_string($part) && trim($part) !== ''));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['report_file' => $message]);
    }
}
