<?php

namespace App\Http\Controllers;

use App\Models\CacApplication;
use App\Models\CacProviderEvent;
use App\Services\Cac\CacWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class CacWebhookController extends Controller
{
    public function __invoke(Request $request, CacWorkflowService $workflow): JsonResponse
    {
        $secret = (string) (config('cac.callback_secret') ?: config('cac.webhook_secret'));
        $raw = $request->getContent();
        abort_unless($secret !== '' && hash_equals(hash_hmac('sha256', $raw, $secret), (string) $request->header('x-cac-signature')), 401);
        $payload = $request->json()->all();
        $eventReference = (string) ($payload['event_reference'] ?? hash('sha256', $raw));
        $providerReference = (string) ($payload['transaction_reference'] ?? $payload['reference'] ?? '');
        $event = CacProviderEvent::firstOrCreate(
            ['provider' => 'cac_vas', 'event_reference' => $eventReference],
            [
                'transaction_reference' => $providerReference,
                'event_type' => (string) ($payload['event'] ?? 'application.status'),
                'new_status' => isset($payload['status']) ? $workflow->normaliseStatus((string) $payload['status']) : null,
                'query_reasons' => $payload['query_reasons'] ?? $payload['affected_fields'] ?? [],
                'payload' => $this->redact($payload),
                'processing_status' => 'received',
                'received_at' => now(),
            ],
        );
        if (! $event->wasRecentlyCreated || $event->processing_status === 'processed') {
            return response()->json(['status' => 'ok', 'duplicate' => true]);
        }

        try {
            $application = CacApplication::where('provider_reference', $providerReference)->firstOrFail();
            $event->update(['cac_application_id' => $application->getKey(), 'old_status' => $application->status]);
            $workflow->applyProviderStatus($application, [
                'status' => $payload['status'] ?? 'under_review',
                'message' => $payload['message'] ?? null,
                'affected_fields' => $payload['affected_fields'] ?? [],
                'details' => $payload['details'] ?? [],
            ], 'callback');
            $event->update(['processing_status' => 'processed', 'processing_result' => 'Application status updated.', 'processed_at' => now()]);
        } catch (Throwable $error) {
            $event->update(['processing_status' => 'failed', 'processing_result' => 'Callback processing failed.', 'error_message' => Str::limit($error->getMessage(), 500)]);

            return response()->json(['status' => 'failed'], 422);
        }

        return response()->json(['status' => 'ok']);
    }

    private function redact(array $payload): array
    {
        foreach (['api_key', 'token', 'identification_number', 'date_of_birth', 'document'] as $key) {
            if (array_key_exists($key, $payload)) {
                $payload[$key] = '[REDACTED]';
            }
        }

        return $payload;
    }
}
