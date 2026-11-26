<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\Customer;
use App\Modules\Identity\Models\CustomerAddress;
use App\Modules\Orders\Models\Order;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Customer::query()->orderByDesc('id');
        if ($request->filled('q')) {
            $term = (string) $request->query('q');
            $query->where(function ($inner) use ($term) {
                $inner->where('name', 'like', '%'.$term.'%')
                    ->orWhere('mobile', 'like', '%'.$term.'%')
                    ->orWhere('email', 'like', '%'.$term.'%');
            });
        }
        $page = $query->paginate(min(100, max(1, (int) $request->query('per_page', 20))));
        $ids = collect($page->items())->pluck('id');
        $totals = Order::query()
            ->whereIn('customer_id', $ids)
            ->selectRaw('customer_id, COUNT(*) as order_count, COALESCE(SUM(total_piasters), 0) as order_total_piasters')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');
        $data = collect($page->items())->map(function (Customer $customer) use ($totals) {
            $row = $totals->get($customer->id);

            return $this->card($customer, (int) ($row->order_count ?? 0), (int) ($row->order_total_piasters ?? 0));
        })->all();

        return ApiResponse::ok($data, [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $customer = Customer::query()->findOrFail($id);
        $orders = Order::query()->where('customer_id', $customer->id)->orderByDesc('id')->get();
        $card = $this->card($customer, $orders->count(), (int) $orders->sum('total_piasters'));
        $card['addresses'] = CustomerAddress::query()->where('customer_id', $customer->id)->orderBy('id')->get()->map(fn (CustomerAddress $address) => [
            'id' => $address->id,
            'label' => $address->label,
            'line' => $address->line,
            'building' => $address->building,
            'floor' => $address->floor,
            'apartment' => $address->apartment,
            'governorate_id' => (int) $address->governorate_id,
            'area_id' => $address->area_id === null ? null : (int) $address->area_id,
            'is_default' => (bool) $address->is_default,
        ])->all();
        $card['order_numbers'] = $orders->pluck('number')->all();

        return ApiResponse::ok($card);
    }

    private function card(Customer $customer, int $count, int $total): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'mobile' => $customer->mobile,
            'email' => $customer->email,
            'order_count' => $count,
            'order_total_piasters' => $total,
        ];
    }
}
