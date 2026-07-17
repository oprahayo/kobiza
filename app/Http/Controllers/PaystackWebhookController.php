<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\WebhookEvent;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class PaystackWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        $secret = (string) config('services.paystack.secret_key');
        $raw = $request->getContent();
        $signature = (string) $request->header('x-paystack-signature');
        abort_unless($secret && hash_equals(hash_hmac('sha512', $raw, $secret), $signature), 401);

        $payload = $request->json()->all();
        $reference = (string) data_get($payload, 'data.reference', '');
        $eventReference = (string) data_get($payload, 'data.id', hash('sha256', $raw));
        $event = WebhookEvent::firstOrCreate(
            ['provider' => 'paystack', 'event_reference' => $eventReference],
            ['event_type' => $payload['event'] ?? 'unknown', 'payload' => $payload, 'processing_status' => 'received'],
        );

        if (! $event->wasRecentlyCreated || $event->processing_status === 'processed') {
            return response()->json(['status' => 'ok', 'duplicate' => true]);
        }

        try {
            if (($payload['event'] ?? null) === 'charge.success') {
                $payment = Payment::where('provider', 'paystack')->where('gateway_reference', $reference)->firstOrFail();
                abort_unless((int) data_get($payload, 'data.amount') === (int) round((float) $payment->amount * 100), 422);
                abort_unless(strtoupper((string) data_get($payload, 'data.currency')) === $payment->currency, 422);
                $payments->confirmGateway($payment, $payload['data'] ?? []);
            }
            $event->update(['processing_status' => 'processed', 'processed_at' => now()]);
        } catch (Throwable $error) {
            $event->update(['processing_status' => 'failed', 'error_message' => $error->getMessage()]);
            report($error);

            return response()->json(['status' => 'failed'], 422);
        }

        return response()->json(['status' => 'ok']);
    }
}
