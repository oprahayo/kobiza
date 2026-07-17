<?php

namespace App\Services\Cac;

class CacMockProvider extends CacSandboxProvider
{
    public function __construct(private array $responses = []) {}

    public function name(): string
    {
        return 'mock';
    }

    public function checkBusinessName(array $data): array
    {
        return $this->responses['checkBusinessName'] ?? parent::checkBusinessName($data);
    }

    public function registerBusinessName(array $data): array
    {
        return $this->responses['registerBusinessName'] ?? parent::registerBusinessName($data);
    }

    public function updateQueriedApplication(string $reference, array $data): array
    {
        return $this->responses['updateQueriedApplication'] ?? parent::updateQueriedApplication($reference, $data);
    }

    public function checkApplicationStatus(string $reference): array
    {
        return $this->responses['checkApplicationStatus'] ?? parent::checkApplicationStatus($reference);
    }

    public function downloadCertificate(string $reference): array
    {
        return $this->responses['downloadCertificate'] ?? parent::downloadCertificate($reference);
    }

    public function downloadStatusReport(string $reference): array
    {
        return $this->responses['downloadStatusReport'] ?? parent::downloadStatusReport($reference);
    }

    public function verifyByRegistrationNumber(string $value, array $options = []): array
    {
        return $this->responses['verifyByRegistrationNumber'] ?? parent::verifyByRegistrationNumber($value, $options);
    }

    public function verifyByBusinessName(string $value, array $options = []): array
    {
        return $this->responses['verifyByBusinessName'] ?? parent::verifyByBusinessName($value, $options);
    }

    public function verifyByTin(string $value, array $options = []): array
    {
        return $this->responses['verifyByTin'] ?? parent::verifyByTin($value, $options);
    }
}
