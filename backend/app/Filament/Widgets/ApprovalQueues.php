<?php

namespace App\Filament\Widgets;

use App\Enums\DriverStatus;
use App\Enums\KitchenStatus;
use App\Enums\PayoutStatus;
use App\Enums\RefundStatus;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\Kitchen;
use App\Models\Payout;
use App\Models\Refund;
use App\Models\Report;
use Filament\Widgets\Widget;

/** "What needs me now": every queue that blocks cooks, drivers or customers. */
class ApprovalQueues extends Widget
{
    protected static ?int $sort = 3;

    protected string $view = 'filament.widgets.approval-queues';

    protected int|string|array $columnSpan = 1;

    protected function getViewData(): array
    {
        return ['queues' => [
            ['label' => 'Kitchens to approve', 'count' => Kitchen::where('status', KitchenStatus::Pending)->count(), 'url' => route('filament.admin.resources.kitchens.index', ['activeTab' => 'pending']), 'tone' => 'warning'],
            ['label' => 'Drivers to verify (KYC)', 'count' => Driver::where('status', DriverStatus::PendingReview)->count(), 'url' => route('filament.admin.resources.drivers.index', ['activeTab' => 'review']), 'tone' => 'warning'],
            ['label' => 'Safety reports', 'count' => Report::where('status', 'open')->count(), 'url' => route('filament.admin.resources.reports.index'), 'tone' => 'danger'],
            ['label' => 'Refunds to approve', 'count' => Refund::where('status', RefundStatus::Pending)->count(), 'url' => route('filament.admin.resources.refunds.index'), 'tone' => 'info'],
            ['label' => 'Unpaid subscription invoices', 'count' => Invoice::where('status', 'open')->count(), 'url' => route('filament.admin.resources.invoices.index'), 'tone' => 'gray'],
            ['label' => 'Payouts to send', 'count' => Payout::where('status', PayoutStatus::Pending)->count(), 'url' => route('filament.admin.resources.payouts.index'), 'tone' => 'gray'],
        ]];
    }
}
