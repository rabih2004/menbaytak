<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use Illuminate\Http\Request;

abstract class DriverController extends Controller
{
    protected function driver(Request $request): Driver
    {
        $driver = $request->user()->driver;

        abort_unless($driver, 404, __('api/driver.not_registered'));

        return $driver;
    }

    protected function approvedDriver(Request $request): Driver
    {
        $driver = $this->driver($request);

        abort_unless($driver->isApproved(), 403, __('api/driver.not_approved'));

        return $driver;
    }
}
