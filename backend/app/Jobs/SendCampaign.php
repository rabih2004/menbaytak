<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\Device;
use App\Services\Push\FcmClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/** Sends a campaign to every device of the chosen audience (push channel; SMS/WhatsApp use the same providers). */
class SendCampaign implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public function __construct(public int $campaignId)
    {
        $this->onQueue('notifications');
    }

    public function handle(FcmClient $fcm): void
    {
        $campaign = Campaign::find($this->campaignId);

        if (! $campaign || ! in_array($campaign->status, ['sending', 'scheduled'], true)) {
            return;
        }

        $campaign->update(['status' => 'sending']);

        $apps = match ($campaign->audience) {
            'customers' => ['customer'],
            'kitchens' => ['kitchen'],
            'drivers' => ['driver'],
            default => ['customer', 'kitchen', 'driver'],
        };

        $zones = $campaign->filters['zone_ids'] ?? [];
        $sent = 0;

        Device::query()
            ->whereIn('app', $apps)
            ->whereNotNull('push_token')
            ->whereHas('user', fn (Builder $q) => $q->where('status', 'active'))
            ->when($zones, fn (Builder $q) => $q->whereHas('user.addresses', fn (Builder $a) => $a->whereIn('zone_id', $zones)))
            ->with('user:id,locale')
            ->chunkById(500, function ($devices) use ($campaign, $fcm, &$sent) {
                foreach ($devices as $device) {
                    $locale = $device->user->locale ?? 'ar';

                    $sent += (int) $fcm->send($device, [
                        'title' => $campaign->getTranslation('title', $locale),
                        'body' => $campaign->getTranslation('body', $locale),
                        'data' => array_filter(['type' => 'campaign', 'campaign_id' => $campaign->id, 'link' => $campaign->deep_link]),
                        'channel' => 'marketing',
                        'priority' => 'normal',
                    ]);
                }
            });

        $campaign->update(['status' => 'sent', 'sent_at' => now(), 'recipients_count' => $sent]);
    }
}
