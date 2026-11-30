<?php

use App\Enums\DocumentStatus;
use App\Enums\DriverStatus;
use App\Enums\KitchenStatus;
use App\Models\DriverDocument;
use App\Models\DriverLocation;
use App\Models\KitchenDocument;
use App\Services\Billing\SubscriptionService;
use App\Services\Trust\DriverStandards;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('subscriptions:process', function (SubscriptionService $subscriptions) {
    $this->info(json_encode($subscriptions->process()));
})->purpose('Renewal invoices, grace periods and suspensions for kitchen and driver plans');

Artisan::command('locations:prune', function () {
    $days = (int) platform('dispatch.location_retention_days');

    // Keep GPS trails attached to orders with an open ticket (disputes)
    $deleted = DriverLocation::where('recorded_at', '<', now()->subDays($days))
        ->where(fn ($q) => $q->whereNull('delivery_id')->orWhereNotIn('delivery_id', function ($sub) {
            $sub->select('deliveries.id')->from('deliveries')
                ->join('tickets', 'tickets.order_id', '=', 'deliveries.order_id')
                ->whereIn('tickets.status', ['open', 'pending']);
        }))
        ->delete();

    $this->info("Pruned {$deleted} GPS points");
})->purpose('Delete driver GPS points older than the retention period');

Artisan::command('drivers:enforce-standards', function (DriverStandards $standards) {
    $this->info(json_encode($standards->enforce()));
})->purpose('Document expiry reminders and pauses, rating/completion warnings and suspensions');

Artisan::command('kyc:purge-rejected', function () {
    $cutoff = now()->subDays((int) platform('kyc.rejected_documents_retention_days'));
    $purged = 0;

    // Rejected documents, and every document of a rejected applicant, once the retention period is over
    $sets = [
        DriverDocument::where('status', DocumentStatus::Rejected)->where('reviewed_at', '<', $cutoff),
        DriverDocument::whereHas('driver', fn ($q) => $q->where('status', DriverStatus::Rejected)->where('updated_at', '<', $cutoff)),
        KitchenDocument::where('status', DocumentStatus::Rejected)->where('reviewed_at', '<', $cutoff),
        KitchenDocument::whereHas('kitchen', fn ($q) => $q->where('status', KitchenStatus::Rejected)->where('updated_at', '<', $cutoff)),
    ];

    foreach ($sets as $query) {
        $query->each(function ($document) use (&$purged) {
            Storage::disk($document->disk)->delete($document->path);
            $document->delete();
            $purged++;
        });
    }

    activity('KycRetention')->withProperties(['purged' => $purged])->log('purged');
    $this->info("Purged {$purged} KYC documents");
})->purpose('Delete ID and selfie files of rejected applicants after the retention period');

// ---- Schedule (run `php artisan schedule:work` locally, cron `schedule:run` in production) ----

Schedule::command('orders:release-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('dispatch:sweep')->everyMinute()->withoutOverlapping();
Schedule::command('subscriptions:process')->dailyAt('06:00');
Schedule::command('locations:prune')->dailyAt('03:30');
Schedule::command('kyc:purge-rejected')->dailyAt('04:00');
Schedule::command('drivers:enforce-standards')->dailyAt('05:00');
Schedule::command('activitylog:clean')->weekly();
