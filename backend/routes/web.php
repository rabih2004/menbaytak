<?php

use App\Enums\StaffRole;
use App\Models\DriverDocument;
use App\Models\KitchenDocument;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::redirect('/', '/admin');

// Admin language switch (Arabic renders the panel right-to-left)
Route::get('admin/locale/{locale}', function (string $locale) {
    abort_unless(in_array($locale, config('menbaytak.locales'), true), 404);

    auth()->user()?->forceFill(['locale' => $locale])->save();
    session(['admin_locale' => $locale]);

    return back();
})->middleware(['web', 'auth'])->name('admin.locale');

/*
| KYC files on local/private storage. Reachable only through a short-lived signed link
| generated in the admin, and only by staff with the KYC reviewer or super-admin role.
*/
Route::get('kyc/{type}/{id}', function (string $type, int $id) {
    $user = auth()->user();
    abort_unless($user?->is_staff && $user->hasAnyRole([StaffRole::SuperAdmin->value, StaffRole::KycReviewer->value]), 403);

    $document = match ($type) {
        'driver_document' => DriverDocument::findOrFail($id),
        'kitchen_document' => KitchenDocument::findOrFail($id),
        default => abort(404),
    };

    return Storage::disk($document->disk)->response($document->path, headers: [
        'Cache-Control' => 'no-store, private',
        'X-Robots-Tag' => 'noindex',
    ]);
})->middleware(['web', 'signed'])->name('kyc.file');
