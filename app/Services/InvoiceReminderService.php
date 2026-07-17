<?php

namespace App\Services;

use App\Mail\InvoiceMail;
use App\Models\Business;
use App\Models\Invoice;
use App\Models\InvoiceReminderSchedule;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class InvoiceReminderService
{
    public function __construct(private readonly AuditLogger $auditLogger, private readonly InvoiceService $invoices) {}

    public function schedule(Business $business, Invoice $invoice, User $user, array $data): InvoiceReminderSchedule
    {
        abort_unless($invoice->business_id === $business->getKey(), 404);
        $date = match ($data['timing']) {
            'before_due' => $invoice->due_date->copy()->subDays(abs((int) $data['offset_days']))->startOfDay()->addHours(9),
            'on_due' => $invoice->due_date->copy()->startOfDay()->addHours(9),
            'overdue' => $invoice->due_date->copy()->addDays(abs((int) $data['offset_days']))->startOfDay()->addHours(9),
            default => now()->parse($data['scheduled_for']),
        };
        $schedule = $invoice->reminderSchedules()->create([
            'business_id' => $business->getKey(), 'timing' => $data['timing'], 'offset_days' => (int) ($data['offset_days'] ?? 0),
            'channel' => $data['channel'], 'scheduled_for' => $date, 'status' => 'scheduled', 'created_by' => $user->getKey(),
        ]);
        $this->auditLogger->log('invoice.reminder_scheduled', $business, $user, $schedule, newValues: ['invoice' => $invoice->invoice_number, 'scheduled_for' => $date]);

        return $schedule;
    }

    public function send(Business $business, Invoice $invoice, ?User $user = null, ?InvoiceReminderSchedule $schedule = null, string $channel = 'email'): void
    {
        if ((float) $invoice->fresh()->balance_total <= 0 || $invoice->status === 'paid') {
            $invoice->reminderSchedules()->whereIn('status', ['scheduled', 'paused'])->update(['status' => 'cancelled']);

            return;
        }
        $recipient = $invoice->customer?->email;
        $status = 'sent';
        $error = null;
        try {
            if ($channel === 'email') {
                if (! $recipient) {
                    throw new \RuntimeException('Customer email is missing.');
                }
                Mail::to($recipient)->send(new InvoiceMail($invoice->loadMissing(['customer', 'items'])));
            } elseif ($channel === 'in_app') {
                $business->merchantNotifications()->create([
                    'type' => 'invoice_reminder',
                    'priority' => 'normal',
                    'title' => 'Payment reminder ready',
                    'message' => "{$invoice->invoice_number} has {$invoice->currency} {$invoice->balance_total} outstanding.",
                    'action_url' => route('invoices.show', $invoice),
                    'data' => ['invoice_id' => $invoice->getKey()],
                ]);
            }
        } catch (\Throwable $exception) {
            $status = 'failed';
            $error = $exception->getMessage();
        }
        $invoice->reminderLogs()->create([
            'business_id' => $business->getKey(), 'invoice_reminder_schedule_id' => $schedule?->getKey(), 'channel' => $channel,
            'recipient' => $recipient, 'status' => $status, 'message' => "Reminder for {$invoice->invoice_number}; balance {$invoice->currency} {$invoice->balance_total}.",
            'error_message' => $error, 'sent_by' => $user?->getKey(),
        ]);
        if ($schedule) {
            $schedule->update(['status' => $status, 'last_sent_at' => $status === 'sent' ? now() : null]);
        }
        $this->invoices->activity($invoice, $business, $user, 'reminder', "Payment reminder {$status} via {$channel}.");
        $this->auditLogger->log('invoice.reminder_'.$status, $business, $user, $invoice, newValues: ['channel' => $channel, 'recipient' => $recipient]);
        if ($status === 'failed') {
            throw new \RuntimeException($error);
        }
    }

    public function processDue(): int
    {
        $processed = 0;
        InvoiceReminderSchedule::with(['invoice.customer', 'invoice.business'])->where('status', 'scheduled')->where('scheduled_for', '<=', now())->chunkById(100, function ($schedules) use (&$processed) {
            foreach ($schedules as $schedule) {
                try {
                    $this->send($schedule->invoice->business, $schedule->invoice, null, $schedule, $schedule->channel);
                } catch (\Throwable) {
                    // Failure is logged by send(); continue processing the queue.
                }
                $processed++;
            }
        });

        return $processed;
    }
}
