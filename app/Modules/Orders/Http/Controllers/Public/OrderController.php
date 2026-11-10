<?php

namespace App\Modules\Orders\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\OptionalCustomer;
use App\Modules\Orders\Actions\OrderWorkflow;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Models\Order;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function store(Request $request, PlaceOrder $action, OptionalCustomer $customers): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key', '');
        $token = (string) $request->header('X-Cart-Token', '');
        if ($key === '' || $token === '') {
            throw new BusinessException('validation_error', [
                'ar' => 'مفتاح التكرار وترويسة السلة مطلوبان',
                'en' => 'Idempotency key and cart token are required',
            ], 422, $key === '' ? 'Idempotency-Key' : 'X-Cart-Token');
        }
        $result = $action->handle($request->all(), $customers->resolve($request), $token, $key);
        $body = $result['body'];
        if (($body['meta'] ?? null) === []) {
            $body['meta'] = (object) [];
        }

        return response()->json($body, $result['status']);
    }

    public function track(Request $request, OrderWorkflow $workflow): JsonResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string'],
            'mobile' => ['required', 'string'],
        ]);

        return ApiResponse::ok($workflow->track($data['number'], $data['mobile']));
    }

    public function cancelGuest(Request $request, string $number, OrderWorkflow $workflow): JsonResponse
    {
        $data = $request->validate([
            'mobile' => ['required', 'string'],
            'reason' => ['required', 'string'],
        ]);
        $order = Order::query()->where('number', $number)->firstOrFail();

        return ApiResponse::ok(['number' => $workflow->cancel($order, $data['reason'], $data['mobile'])->number, 'status' => 'cancelled']);
    }

    public function mine(Request $request): JsonResponse
    {
        $page = Order::query()->where('customer_id', $request->user()->id)->orderByDesc('id')->paginate(20);

        return ApiResponse::ok(collect($page->items())->map(fn (Order $order) => $this->summary($order))->all(), [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function show(Request $request, string $number, OrderWorkflow $workflow): JsonResponse
    {
        $order = Order::query()->where('number', $number)->firstOrFail();
        $workflow->owns($order, $request->user());

        return ApiResponse::ok($this->summary($order->load('lines')));
    }

    public function cancel(Request $request, string $number, OrderWorkflow $workflow): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string']]);
        $order = Order::query()->where('number', $number)->firstOrFail();
        $workflow->owns($order, $request->user());
        $order = $workflow->cancel($order, $data['reason']);

        return ApiResponse::ok(['number' => $order->number, 'status' => $order->status]);
    }

    public function returnOrder(Request $request, string $number, OrderWorkflow $workflow): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string'],
            'unopened_ack' => ['required', 'boolean'],
        ]);
        $order = Order::query()->where('number', $number)->firstOrFail();
        $workflow->owns($order, $request->user());
        $order = $workflow->requestReturn($order, $data['reason'], (bool) $data['unopened_ack']);

        return ApiResponse::ok(['number' => $order->number, 'status' => $order->status]);
    }

    private function summary(Order $order): array
    {
        return [
            'number' => $order->number,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'total_piasters' => (int) $order->total_piasters,
            'tracking_number' => $order->tracking_number,
        ];
    }
}
