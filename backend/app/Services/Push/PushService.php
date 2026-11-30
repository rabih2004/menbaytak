<?php

namespace App\Services\Push;

use App\Models\User;

/** Sends a push to all of a user's devices for one app (customer | kitchen | driver). */
class PushService
{
    public function __construct(protected FcmClient $fcm) {}

    public function toUser(User $user, string $app, array $message): int
    {
        $sent = 0;

        // The single mobile app receives every role's notifications (customer, kitchen, driver)
        $apps = $app === 'web' ? ['web'] : [$app, 'mobile'];

        foreach ($user->devices()->whereIn('app', $apps)->whereNotNull('push_token')->get() as $device) {
            $sent += (int) $this->fcm->send($device, $message);
        }

        return $sent;
    }
}
