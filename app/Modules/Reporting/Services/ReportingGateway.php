<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Orders\Models\Order;
use Illuminate\Database\Eloquent\Builder;

final class ReportingGateway
{
    public function orders(): Builder
    {
        return Order::query();
    }
}
