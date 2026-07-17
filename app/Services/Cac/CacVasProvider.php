<?php

namespace App\Services\Cac;

use App\Contracts\CacProviderInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CacVasProvider implements CacProviderInterface
{
    public function __construct(private readonly array $credentials = []) {}

    public function name(): string
    {
        return 'cac_vas';
    }

    public function checkBusinessName(array $data): array
    {
        return $this->post('check_name', $data);
    }

    public function registerBusinessName(array $data): array
    {
        return $this->post('register_name', $data);
    }

    public function updateQueriedApplication(string $reference, array $data): array
    {
        return $this->post('update_application', ['transactionRef' => $reference, ...$data]);
    }

    public function checkApplicationStatus(string $reference): array
    {
        return $this->get('status', $reference);
    }

    public function downloadCertificate(string $reference): array
    {
        return $this->download('certificate', $reference);
    }

    public function downloadStatusReport(string $reference): array
    {
        return $this->download('status_report', $reference);
    }

    public function verifyByRegistrationNumber(string $value, array $options = []): array
    {
        return $this->post('verify_registration', ['registration_number' => $value, ...$options]);
    }

    public function verifyByBusinessName(string $value, array $options = []): array
    {
        return $this->post('verify_name', ['business_name' => $value, ...$options]);
    }

    public function verifyByTin(string $value, array $options = []): array
    {
        return $this->post('verify_tin', ['tin' => $value, ...$options]);
    }

    private function request(): PendingRequest
    {
        $baseUrl = rtrim((string) ($this->credentials['base_url'] ?? config('cac.base_url')), '/');
        $apiKey = (string) ($this->credentials['api_key'] ?? config('cac.api_key'));
        if (! config('cac.live') || $baseUrl === '' || $apiKey === '') {
            throw new RuntimeException('CAC live integration is not configured.');
        }
        if (parse_url($baseUrl, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('CAC live integration requires a secure HTTPS base URL.');
        }

        return Http::baseUrl($baseUrl)->acceptJson()->asJson()->timeout(config('cac.timeout'))->retry(2, 400)->withHeaders([
            'x-api-key' => $apiKey,
            'x-kobiza-priority-service' => config('cac.priority_service') ? 'true' : 'false',
        ]);
    }

    private function post(string $endpoint, array $data): array
    {
        return $this->request()->post($this->path($endpoint), $data)->throw()->json();
    }

    private function get(string $endpoint, string $reference): array
    {
        return $this->request()->get($this->path($endpoint, $reference))->throw()->json();
    }

    private function download(string $endpoint, string $reference): array
    {
        $response = $this->request()->get($this->path($endpoint, $reference))->throw();

        return ['content' => $response->body(), 'mime_type' => $response->header('content-type') ?: 'application/pdf', 'filename' => $endpoint.'-'.$reference.'.pdf'];
    }

    private function path(string $key, ?string $reference = null): string
    {
        $path = (string) config("cac.endpoints.{$key}");

        return str_replace('{reference}', rawurlencode((string) $reference), $path);
    }
}
