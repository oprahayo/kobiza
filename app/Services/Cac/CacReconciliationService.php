<?php

namespace App\Services\Cac;

use App\Models\CacApplication;
use Throwable;

class CacReconciliationService
{
    public function __construct(private readonly CacProviderManager $providers, private readonly CacWorkflowService $workflow) {}

    public function run(?CacApplication $only = null): array
    {
        $query = CacApplication::query()->where(function ($scope) {
            $scope->where(function ($provider) {
                $provider->whereIn('status', ['submitted', 'under_review', 'conditional_approval', 'needs_correction'])
                    ->whereNotNull('provider_reference');
            })->orWhere(function ($paid) {
                $paid->where('status', 'ready_to_submit')->whereNotNull('paid_at');
            })->orWhere(function ($documents) {
                $documents->where('status', 'approved')->whereNotNull('provider_reference');
            });
        })
            ->when(! $only, fn ($q) => $q->where(fn ($due) => $due->whereNull('next_reconcile_at')->orWhere('next_reconcile_at', '<=', now())))
            ->when($only, fn ($q) => $q->whereKey($only->getKey()))->limit(100);
        $processed = 0;
        $failed = 0;
        $awaitingSubmission = 0;
        foreach ($query->get() as $application) {
            try {
                if ($application->status === 'ready_to_submit') {
                    $application->increment('reconciliation_attempts');
                    $application->update(['next_reconcile_at' => now()->addMinutes(config('cac.status_poll_interval'))]);
                    $application->business->merchantNotifications()->firstOrCreate(
                        ['type' => 'cac_submission', 'action_url' => route('cac.applications.show', $application->public_reference), 'read_at' => null],
                        ['user_id' => $application->user_id, 'title' => 'CAC application ready to submit', 'message' => 'Payment is confirmed. Review and submit the application to CAC.', 'data' => ['application_reference' => $application->public_reference]],
                    );
                    $awaitingSubmission++;
                    $processed++;

                    continue;
                }
                if ($application->status === 'approved') {
                    $application->increment('reconciliation_attempts');
                    $delivered = $this->workflow->retrieveApprovedDocuments($application);
                    $processed += $delivered ? 1 : 0;
                    $failed += $delivered ? 0 : 1;

                    continue;
                }
                $result = $this->providers->provider()->checkApplicationStatus($application->provider_reference);
                $application->increment('reconciliation_attempts');
                $this->workflow->applyProviderStatus($application->fresh(), $result, 'reconciliation');
                $processed++;
            } catch (Throwable $error) {
                $application->increment('reconciliation_attempts');
                $application->update(['last_provider_check_at' => now(), 'next_reconcile_at' => now()->addMinutes(config('cac.status_poll_interval'))]);
                report($error);
                $failed++;
            }
        }

        return compact('processed', 'failed', 'awaitingSubmission');
    }
}
