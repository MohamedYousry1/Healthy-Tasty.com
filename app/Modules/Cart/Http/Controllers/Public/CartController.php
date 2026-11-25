<?php

namespace App\Modules\Cart\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Cart\Services\CartService;
use App\Modules\Identity\Services\OptionalCustomer;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function store(Request $request, CartService $carts, OptionalCustomer $customers): JsonResponse
    {
        $cart = $carts->create($customers->resolve($request));

        return ApiResponse::ok($carts->present($cart->load('items')), status: 201);
    }

    public function show(Request $request, CartService $carts): JsonResponse
    {
        return ApiResponse::ok($carts->present($this->cart($request, $carts)));
    }

    public function storeItem(Request $request, CartService $carts): JsonResponse
    {
        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'qty' => ['required', 'integer', 'min:1'],
        ]);
        $cart = $carts->addItem($this->cart($request, $carts), (int) $data['product_variant_id'], (int) $data['qty']);

        return ApiResponse::ok($carts->present($cart), status: 201);
    }

    public function updateItem(Request $request, int $id, CartService $carts): JsonResponse
    {
        $data = $request->validate(['qty' => ['required', 'integer', 'min:1']]);
        $cart = $carts->updateItem($this->cart($request, $carts), $id, (int) $data['qty']);

        return ApiResponse::ok($carts->present($cart));
    }

    public function deleteItem(Request $request, int $id, CartService $carts): JsonResponse
    {
        $cart = $carts->deleteItem($this->cart($request, $carts), $id);

        return ApiResponse::ok($carts->present($cart));
    }

    public function applyCoupon(Request $request, CartService $carts): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:50']]);
        $cart = $carts->applyCoupon($this->cart($request, $carts), $data['code']);

        return ApiResponse::ok($carts->present($cart));
    }

    public function removeCoupon(Request $request, CartService $carts): JsonResponse
    {
        $cart = $carts->removeCoupon($this->cart($request, $carts));

        return ApiResponse::ok($carts->present($cart));
    }

    public function quote(Request $request, CartService $carts): JsonResponse
    {
        $data = $request->validate([
            'governorate_id' => ['required', 'integer'],
            'area_id' => ['nullable', 'integer'],
        ]);
        $quote = $carts->quote($this->cart($request, $carts), (int) $data['governorate_id'], isset($data['area_id']) ? (int) $data['area_id'] : null);

        return ApiResponse::ok([
            'shipping_fee_piasters' => $quote->shipping_fee_piasters,
            'eta_min_days' => $quote->eta_min_days,
            'eta_max_days' => $quote->eta_max_days,
            'amount_remaining_for_free_shipping_piasters' => $quote->amount_remaining_for_free_shipping_piasters,
            'total_piasters' => $quote->total_piasters,
        ]);
    }

    private function cart(Request $request, CartService $carts): \App\Modules\Cart\Models\Cart
    {
        $token = (string) $request->header('X-Cart-Token', '');
        if ($token === '') {
            throw new BusinessException('validation_error', [
                'ar' => 'ترويسة السلة مطلوبة',
                'en' => 'Cart token header is required',
            ], 422, 'X-Cart-Token');
        }

        return $carts->find($token);
    }
}
