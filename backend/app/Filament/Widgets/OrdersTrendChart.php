<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Models\Order;
use Filament\Widgets\ChartWidget;

/** Delivered vs cancelled/rejected orders per day, last 14 days. */
class OrdersTrendChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Orders · last 14 days';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 2;

    protected ?string $pollingInterval = null;

    protected function getData(): array
    {
        $days = collect(range(13, 0))->map(fn ($i) => now()->subDays($i)->toDateString());

        $rows = Order::where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->selectRaw('DATE(created_at) AS d, status, COUNT(*) AS n')
            ->groupBy('d', 'status')
            ->get()
            ->groupBy('d');

        $count = fn (string $day, array $statuses) => (int) ($rows[$day] ?? collect())
            ->filter(fn ($r) => in_array($r->status instanceof OrderStatus ? $r->status->value : $r->status, $statuses, true))
            ->sum('n');

        return [
            'datasets' => [
                [
                    'label' => 'Delivered',
                    'data' => $days->map(fn ($d) => $count($d, ['delivered']))->all(),
                    'backgroundColor' => '#C2410C',
                    'borderRadius' => 4,
                ],
                [
                    'label' => 'Cancelled / rejected',
                    'data' => $days->map(fn ($d) => $count($d, ['cancelled', 'rejected', 'failed']))->all(),
                    'backgroundColor' => '#D6D3D1',
                    'borderRadius' => 4,
                ],
            ],
            'labels' => $days->map(fn ($d) => now()->parse($d)->translatedFormat('d M'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => [
                'x' => ['stacked' => true, 'grid' => ['display' => false]],
                'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
        ];
    }
}
