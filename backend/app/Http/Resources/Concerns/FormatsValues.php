<?php

namespace App\Http\Resources\Concerns;

use App\Models\ExchangeRate;
use Illuminate\Support\Facades\Storage;

trait FormatsValues
{
    protected function url(?string $path, string $disk = 'public'): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http')) {
            return $path;
        }

        return ($cdn = config('filesystems.cdn_url')) ? rtrim($cdn, '/').'/'.$path : Storage::disk($disk)->url($path);
    }

    /** Price in USD with the LBP equivalent at the admin's current rate. */
    protected function price(float|string|null $amount): ?array
    {
        if ($amount === null) {
            return null;
        }

        $rate = ExchangeRate::current();

        return [
            'amount' => round((float) $amount, 2),
            'currency' => 'USD',
            'formatted' => money($amount),
            'lbp' => $rate ? (int) round((float) $amount * $rate, -3) : null,
        ];
    }

    /** Both languages, for edit screens in the kitchen dashboard. */
    protected function translations(string $field): array
    {
        return method_exists($this->resource, 'getTranslations') ? $this->resource->getTranslations($field) : [];
    }

    protected function wantsTranslations($request): bool
    {
        return $request->boolean('translations');
    }
}
