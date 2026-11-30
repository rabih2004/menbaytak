<?php

namespace App\Services\Trust;

use App\Enums\DocumentStatus;
use App\Enums\DriverStatus;
use App\Models\Driver;
use App\Services\Push\PushService;
use Illuminate\Support\Carbon;

/**
 * Keeps approved drivers trustworthy after onboarding (run daily):
 *  - ID / licence expiry: reminders before, automatic pause (offline, documents marked expired) after;
 *  - ratings and completion: a warning first, suspension if still below after the improvement period.
 * Thresholds are admin-editable settings (drivers.*).
 */
class DriverStandards
{
    public function __construct(protected PushService $push) {}

    /** @return array{reminded: int, paused: int, warned: int, suspended: int} */
    public function enforce(): array
    {
        $stats = ['reminded' => 0, 'paused' => 0, 'warned' => 0, 'suspended' => 0];

        Driver::where('status', DriverStatus::Approved)->with('user')->each(function (Driver $driver) use (&$stats) {
            if ($this->checkExpiry($driver, $stats)) {
                return;
            }

            $this->checkPerformance($driver, $stats);
        });

        return $stats;
    }

    /** @return bool true when the driver was paused (skip further checks today) */
    protected function checkExpiry(Driver $driver, array &$stats): bool
    {
        if ($driver->documentsExpired()) {
            $driver->documents()
                ->whereIn('type', ['national_id_front', 'national_id_back', 'passport', 'driving_licence'])
                ->whereNotNull('expires_at')->where('expires_at', '<', today())
                ->where('status', '!=', DocumentStatus::Expired)
                ->update(['status' => DocumentStatus::Expired]);

            if ($driver->is_online) {
                $driver->update(['is_online' => false]);
                $this->notify($driver, 'documents_expired_title', 'documents_expired');
                $stats['paused']++;
            }

            return true;
        }

        $reminderDays = array_map('intval', (array) platform('drivers.expiry_reminder_days'));

        foreach (['id' => $driver->id_expires_at, 'licence' => $driver->licence_expires_at] as $doc => $expires) {
            $daysLeft = $expires ? (int) today()->diffInDays($expires, false) : null;

            if ($daysLeft !== null && in_array($daysLeft, $reminderDays, true)) {
                $this->notify($driver, 'document_expiring_title', "{$doc}_expiring", ['days' => $daysLeft, 'date' => $expires->toDateString()]);
                $stats['reminded']++;
            }
        }

        return false;
    }

    protected function checkPerformance(Driver $driver, array &$stats): void
    {
        if ($driver->rating_count < (int) platform('drivers.min_ratings_before_enforcement')) {
            return;
        }

        $rating = (float) $driver->rating_avg;
        $completion = (float) $driver->completion_rate;
        $belowSuspend = $rating < (float) platform('drivers.min_rating_suspend')
            || $completion < (float) platform('drivers.min_completion_rate');
        $belowWarning = $belowSuspend || $rating < (float) platform('drivers.min_rating_warning');

        if (! $belowWarning) {
            return;
        }

        $warnedAt = $driver->last_warning_at;
        $improveBy = $warnedAt?->copy()->addDays((int) platform('drivers.days_to_improve'));

        // Already warned and the improvement period is over: suspend
        if ($belowSuspend && $improveBy && $improveBy->isPast() && $this->withinCooldown($warnedAt)) {
            $driver->update([
                'status' => DriverStatus::Suspended,
                'is_online' => false,
                'status_reason' => __('api/driver.suspended_performance', ['rating' => number_format($rating, 2), 'completion' => (int) $completion], 'en'),
            ]);
            activity('DriverStandards')->performedOn($driver)->withProperties(compact('rating', 'completion'))->log('suspended');
            $this->notify($driver, 'suspended_title', 'suspended_performance', ['rating' => number_format($rating, 2), 'completion' => (int) $completion]);
            $stats['suspended']++;

            return;
        }

        if (! $warnedAt || ! $this->withinCooldown($warnedAt)) {
            $driver->update(['warnings_count' => $driver->warnings_count + 1, 'last_warning_at' => now()]);
            activity('DriverStandards')->performedOn($driver)->withProperties(compact('rating', 'completion'))->log('warned');
            $this->notify($driver, 'warning_title', 'warning_performance', [
                'rating' => number_format($rating, 2),
                'completion' => (int) $completion,
                'days' => (int) platform('drivers.days_to_improve'),
            ]);
            $stats['warned']++;
        }
    }

    protected function withinCooldown(Carbon $warnedAt): bool
    {
        return $warnedAt->gt(now()->subDays((int) platform('drivers.warning_cooldown_days')));
    }

    protected function notify(Driver $driver, string $titleKey, string $bodyKey, array $replace = []): void
    {
        $locale = $driver->user->locale ?? 'ar';

        $this->push->toUser($driver->user, 'driver', [
            'title' => __("api/driver.{$titleKey}", [], $locale),
            'body' => __("api/driver.{$bodyKey}", $replace, $locale),
            'data' => ['type' => 'account'],
            'priority' => 'high',
        ]);
    }
}
