<?php

namespace App\Http\Requests;

use App\Models\OrderSetor;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base FormRequest untuk otorisasi aksi pengepul pada order setor miliknya (9.2.2).
 */
abstract class MitraOrderSetorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user || ! $user->isPengepul()) {
            return false;
        }

        $orderNumber = $this->route('orderNumber');
        if (! $orderNumber) {
            return true;
        }

        $order = OrderSetor::with('mitra')->where('order_number', $orderNumber)->first();

        return ! $order || $order->isMitra($user);
    }
}
