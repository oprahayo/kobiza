<?php

namespace App\Services\Cac;

use App\Models\Business;
use App\Models\CacApplication;
use App\Models\CacDocument;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CacDocumentService
{
    private const TYPES = ['passport', 'identification', 'signature', 'supporting_certificate', 'certificate', 'status_report'];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function store(Business $business, CacApplication $application, User $user, string $type, UploadedFile $file): CacDocument
    {
        abort_unless($application->business_id === $business->getKey(), 404);
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['document_type' => 'Choose a valid document type.']);
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $mime = (string) $file->getMimeType();
        $allowed = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        if (! in_array($mime, $allowed, true) || strlen($contents) > 8 * 1024 * 1024) {
            throw ValidationException::withMessages(['document' => 'Upload a JPG, PNG, WebP or PDF file no larger than 8 MB.']);
        }
        if (str_starts_with($contents, 'MZ') || preg_match('/<\?(php|=)|<script\b/i', substr($contents, 0, 65536))) {
            throw ValidationException::withMessages(['document' => 'This file failed the security scan.']);
        }

        [$storedContents, $storedMime, $extension, $warning] = str_starts_with($mime, 'image/')
            ? $this->compressImage($contents)
            : [$contents, 'application/pdf', 'pdf', null];
        $path = "businesses/{$business->getKey()}/cac/{$application->public_reference}/".Str::uuid().'.'.$extension;
        Storage::disk(config('cac.document_disk'))->put($path, Crypt::encryptString($storedContents));
        $document = $business->cacDocuments()->create([
            'cac_application_id' => $application->getKey(), 'public_reference' => Str::random(40),
            'document_type' => $type, 'original_name' => $file->getClientOriginalName(),
            'mime_type' => $storedMime, 'size' => strlen($storedContents), 'storage_path' => $path,
            'checksum' => hash('sha256', $storedContents), 'validation_status' => 'valid',
            'quality_warning' => $warning, 'uploaded_by' => $user->getKey(), 'encrypted_at' => now(),
        ]);
        $this->auditLogger->log('cac.document_uploaded', $business, $user, $document, newValues: ['type' => $type, 'size' => $document->size, 'quality_warning' => $warning]);

        return $document;
    }

    public function storeDrawnSignature(Business $business, CacApplication $application, User $user, string $dataUrl): CacDocument
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $matches)) {
            throw ValidationException::withMessages(['signature_data' => 'Draw the signature again.']);
        }
        $contents = base64_decode($matches[1], true);
        if (! $contents || strlen($contents) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages(['signature_data' => 'The drawn signature is not valid.']);
        }
        $temporary = UploadedFile::fake()->createWithContent('drawn-signature.png', $contents);

        return $this->store($business, $application, $user, 'signature', $temporary);
    }

    public function storeProviderDocument(Business $business, CacApplication $application, string $type, array $payload): CacDocument
    {
        $existing = $business->cacDocuments()->where('cac_application_id', $application->getKey())->where('document_type', $type)->first();
        if ($existing) {
            return $existing;
        }
        $contents = (string) ($payload['content'] ?? '');
        abort_if($contents === '' || ! str_starts_with($contents, '%PDF-') || strlen($contents) > 12 * 1024 * 1024, 422, 'The provider document is invalid.');
        $path = "businesses/{$business->getKey()}/cac/{$application->public_reference}/provider-".Str::uuid().'.pdf';
        Storage::disk(config('cac.document_disk'))->put($path, Crypt::encryptString($contents));

        return $business->cacDocuments()->firstOrCreate(
            ['cac_application_id' => $application->getKey(), 'document_type' => $type],
            ['public_reference' => Str::random(40), 'original_name' => basename((string) ($payload['filename'] ?? $type.'.pdf')), 'mime_type' => 'application/pdf', 'size' => strlen($contents), 'storage_path' => $path, 'checksum' => hash('sha256', $contents), 'validation_status' => 'valid', 'issued_at' => now(), 'encrypted_at' => now()],
        );
    }

    public function contents(CacDocument $document): string
    {
        $stored = Storage::disk(config('cac.document_disk'))->get($document->storage_path);

        return $document->encrypted_at ? Crypt::decryptString($stored) : $stored;
    }

    public function replace(Business $business, CacApplication $application, User $user, CacDocument $old, UploadedFile $file): CacDocument
    {
        abort_unless($old->business_id === $business->getKey() && $old->cac_application_id === $application->getKey(), 404);
        $replacement = $this->store($business, $application, $user, $old->document_type, $file);
        $this->auditLogger->log('cac.document_replaced', $business, $user, $replacement, oldValues: ['document_reference' => $old->public_reference], newValues: ['document_reference' => $replacement->public_reference]);

        return $replacement;
    }

    private function compressImage(string $contents): array
    {
        $source = @imagecreatefromstring($contents);
        if (! $source) {
            throw ValidationException::withMessages(['document' => 'The image could not be read. Try taking a clearer photo.']);
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, 1800 / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        ob_start();
        imagejpeg($target, null, 84);
        $result = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);

        return [$result, 'image/jpeg', 'jpg', ($width < 600 || $height < 600) ? 'This image may be too small. A clearer photo could prevent a CAC query.' : null];
    }
}
