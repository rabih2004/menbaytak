<?php

use App\Enums\StaffRole;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Private channels. Driver location is only visible on an order's channel, so a customer
| sees the driver only during their own active delivery.
*/

Broadcast::channel('App.Models.User.{id}', fn (User $user, int $id) => $user->id === $id);

// Customer of the order, its kitchen team, and the assigned driver
Broadcast::channel('order.{orderId}', function (User $user, int $orderId) {
    $order = Order::with(['kitchen', 'delivery.driver'])->find($orderId);

    return $order && (
        $order->customer_id === $user->id
        || $order->kitchen->userCan($user, 'orders')
        || $order->delivery?->driver?->user_id === $user->id
    );
});

Broadcast::channel('kitchen.{kitchenId}', fn (User $user, int $kitchenId) => (bool) Kitchen::find($kitchenId)?->userCan($user, 'orders'));

Broadcast::channel('driver.{driverId}', fn (User $user, int $driverId) => $user->driver?->id === $driverId);

// Admin live map
Broadcast::channel('ops', fn (User $user) => $user->is_staff
    && $user->hasAnyRole([StaffRole::SuperAdmin->value, StaffRole::Operations->value, StaffRole::Support->value]));
