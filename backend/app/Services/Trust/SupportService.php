<?php

namespace App\Services\Trust;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Models\Order;
use App\Models\Report;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class SupportService
{
    /**
     * Opens a ticket tied to the order. The status log and GPS trail reference are attached
     * automatically; a food-safety issue pauses the kitchen pending review.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function open(User $user, string $role, array $data, ?Order $order = null, array $photos = []): Ticket
    {
        $category = TicketCategory::from($data['category']);

        return DB::transaction(function () use ($user, $role, $data, $order, $photos, $category) {
            $paths = array_map(fn (UploadedFile $p) => $p->store('tickets/'.now()->format('Ym'), 'public'), $photos);

            $ticket = Ticket::create([
                'order_id' => $order?->id,
                'opened_by_id' => $user->id,
                'opened_by_role' => $role,
                'category' => $category,
                'priority' => $category === TicketCategory::FoodSafety ? TicketPriority::Urgent : TicketPriority::Normal,
                'subject' => $data['subject'],
                'attachments' => $paths ?: null,
                'context' => $order ? [
                    'status_log' => $order->statusHistory()->get(['to_status', 'event', 'actor_type', 'created_at'])->toArray(),
                    'delivery_id' => $order->delivery?->id,
                    'driver_id' => $order->delivery?->driver_id,
                    'gps_points' => $order->delivery?->locations()->count() ?? 0,
                ] : null,
            ]);

            $ticket->messages()->create(['user_id' => $user->id, 'body' => $data['message'], 'attachments' => $paths ?: null]);

            if ($category === TicketCategory::FoodSafety && $order) {
                $this->pauseKitchenForSafety($order, $user, $data['message'], $paths);
            }

            return $ticket;
        });
    }

    protected function pauseKitchenForSafety(Order $order, User $reporter, string $details, array $photos): void
    {
        $kitchen = $order->kitchen;

        Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => $kitchen->getMorphClass(),
            'reportable_id' => $kitchen->id,
            'order_id' => $order->id,
            'type' => 'food_safety',
            'details' => $details,
            'photos' => $photos ?: null,
        ]);

        $kitchen->update([
            'is_paused' => true,
            'paused_until' => null,
            'pause_reason' => 'food_safety_review',
        ]);
    }
}
