<?php

namespace App\Services\Cac;

use App\Contracts\CacProviderInterface;
use Illuminate\Support\Str;

class CacSandboxProvider implements CacProviderInterface
{
    public function name(): string
    {
        return 'sandbox';
    }

    public function checkBusinessName(array $data): array
    {
        $name = trim((string) ($data['proposed_name'] ?? ''));
        $prohibited = Str::contains(Str::lower($name), ['federal', 'government', 'central bank', 'cac']);
        if ($prohibited) {
            return ['status' => 'failed', 'guidance' => 'This name contains protected wording. Choose a name without government or regulated terms.', 'recommended_actions' => ['Choose a different business name.'], 'similar_names' => [], 'suggested_names' => [$name.' Ventures'], 'certificate_requirements' => [], 'affected_fields' => ['proposed_name']];
        }

        if (mb_strlen($name) < 3 || blank($data['business_activity'] ?? null)) {
            return ['status' => 'failed', 'guidance' => 'Add a complete proposed name and a clear description of what the business will do.', 'recommended_actions' => ['Describe the main business activity in plain language.'], 'similar_names' => [], 'suggested_names' => [], 'certificate_requirements' => [], 'affected_fields' => ['proposed_name', 'business_activity']];
        }

        return ['status' => 'passed', 'guidance' => 'The proposed name can proceed to registration review.', 'recommended_actions' => ['Review owner details and required documents before payment.'], 'similar_names' => [], 'suggested_names' => [$name.' Enterprise', $name.' Services'], 'certificate_requirements' => [], 'affected_fields' => []];
    }

    public function registerBusinessName(array $data): array
    {
        return ['reference' => 'SAN-'.Str::upper(Str::random(14)), 'status' => 'submitted', 'message' => 'The application was submitted for review.'];
    }

    public function updateQueriedApplication(string $reference, array $data): array
    {
        return ['reference' => $reference, 'status' => 'under_review', 'message' => 'The corrections were submitted for review.'];
    }

    public function checkApplicationStatus(string $reference): array
    {
        return ['reference' => $reference, 'status' => 'under_review', 'message' => 'The application is still under review.'];
    }

    public function downloadCertificate(string $reference): array
    {
        return $this->document('certificate', $reference);
    }

    public function downloadStatusReport(string $reference): array
    {
        return $this->document('status-report', $reference);
    }

    public function verifyByRegistrationNumber(string $value, array $options = []): array
    {
        return $this->verification($value, 'registration_number');
    }

    public function verifyByBusinessName(string $value, array $options = []): array
    {
        return $this->verification($value, 'business_name');
    }

    public function verifyByTin(string $value, array $options = []): array
    {
        return $this->verification($value, 'tin');
    }

    private function verification(string $value, string $type): array
    {
        $clean = trim($value);
        if ($clean === '' || Str::contains(Str::lower($clean), 'not-found')) {
            return ['status' => 'not_found', 'message' => 'No matching CAC record was found. Check the information and try again.', 'details' => []];
        }

        $suffix = strtoupper(substr(hash('sha256', $clean), 0, 7));

        return ['status' => 'verified', 'message' => 'A matching CAC record was found.', 'details' => [
            'registered_name' => $type === 'business_name' ? Str::upper($clean) : 'SANDBOX VERIFIED BUSINESS',
            'registration_number' => $type === 'registration_number' ? Str::upper($clean) : 'BN-'.$suffix,
            'tin' => $type === 'tin' ? $clean : null,
            'entity_type' => 'Business Name', 'status' => 'Active',
            'registered_address' => 'Lagos, Nigeria', 'registration_date' => '2024-01-15',
        ]];
    }

    private function document(string $type, string $reference): array
    {
        $title = $type === 'certificate' ? 'CAC Certificate' : 'CAC Status Report';
        $content = "%PDF-1.4\n% Kobiza sandbox document\n{$title}\nReference: {$reference}\n%%EOF";

        return ['content' => $content, 'mime_type' => 'application/pdf', 'filename' => Str::slug($title).'-'.$reference.'.pdf'];
    }
}
