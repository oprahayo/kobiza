<?php

namespace App\Contracts;

interface CacProviderInterface
{
    public function checkBusinessName(array $data): array;

    public function registerBusinessName(array $data): array;

    public function updateQueriedApplication(string $reference, array $data): array;

    public function checkApplicationStatus(string $reference): array;

    public function downloadCertificate(string $reference): array;

    public function downloadStatusReport(string $reference): array;

    public function verifyByRegistrationNumber(string $value, array $options = []): array;

    public function verifyByBusinessName(string $value, array $options = []): array;

    public function verifyByTin(string $value, array $options = []): array;

    public function name(): string;
}
