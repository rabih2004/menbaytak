<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * KYC files live on the private disk and are only opened through short-lived
 * signed links. Every view is written to the audit log.
 */
trait PrivateDocument
{
    public function temporaryUrl(): string
    {
        activity('KycView')
            ->causedBy(auth()->user())
            ->performedOn($this)
            ->withProperties(['type' => $this->type])
            ->log('viewed');

        $minutes = (int) config('menbaytak.kyc.signed_url_minutes', 5);
        $disk = Storage::disk($this->disk);

        return $disk->providesTemporaryUrls() && config("filesystems.disks.{$this->disk}.driver") === 's3'
            ? $disk->temporaryUrl($this->path, now()->addMinutes($minutes))
            : URL::temporarySignedRoute('kyc.file', now()->addMinutes($minutes), [
                'type' => $this->getMorphClass(),
                'id' => $this->id,
            ]);
    }
}
