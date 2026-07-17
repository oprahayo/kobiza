<?php

use App\Models\Business;
use App\Services\Cac\CacReconciliationService;
use App\Services\InvoiceReminderService;
use App\Services\MarketingAutomationService;
use App\Services\OrderLifecycleService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('kobiza:expire-order-reservations', function () {
    $count = app(OrderLifecycleService::class)->expireReservations();
    $this->info("Expired {$count} unpaid order reservation(s).");
})->purpose('Release stock reserved by unpaid online orders after their payment window.');

Schedule::command('kobiza:expire-order-reservations')->everyMinute()->withoutOverlapping();

Artisan::command('kobiza:send-invoice-reminders', function () {
    $count = app(InvoiceReminderService::class)->processDue();
    $this->info("Processed {$count} invoice reminder(s).");
})->purpose('Send scheduled invoice payment reminders and stop paid invoice sequences.');

Schedule::command('kobiza:send-invoice-reminders')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('kobiza:reconcile-cac', function () {
    $result = app(CacReconciliationService::class)->run();
    $this->info("CAC reconciliation: {$result['processed']} processed, {$result['failed']} failed, {$result['awaitingSubmission']} awaiting submission.");
})->purpose('Reconcile CAC applications that have not received a recent callback.');

$cacPollMinutes = max(1, min(59, (int) config('cac.status_poll_interval')));
Schedule::command('kobiza:reconcile-cac')->cron("*/{$cacPollMinutes} * * * *")->withoutOverlapping();

Artisan::command('kobiza:process-marketing', function () {
    $automation = app(MarketingAutomationService::class);
    $totals = ['campaign_messages' => $automation->processScheduledCampaigns()];
    Business::where('status', 'active')->orderBy('id')->each(function (Business $business) use ($automation, &$totals) {
        foreach ($automation->process($business) as $key => $value) {
            $totals[$key] = ($totals[$key] ?? 0) + $value;
        }
    });
    $this->info('Marketing automation: '.collect($totals)->map(fn ($value, $key) => str_replace('_', ' ', $key)." {$value}")->implode(', '));
})->purpose('Process scheduled campaigns, abandoned carts, product alerts, loyalty expiry and referral rewards.');

Schedule::command('kobiza:process-marketing')->everyFiveMinutes()->withoutOverlapping();
