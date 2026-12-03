<?php

namespace App\Http\Requests;

use App\Models\OrderSetor;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 9.2.2 · Validasi penolakan order setor oleh pengepul (PPLTIMB-189).
 * Alasan penolakan wajib diisi.
 */
class TolakOrderSetorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user || ! $user->isPengepul()) {
            return false;
        }

        $orderNumber = $this->route('orderNumber');
        if ($orderNumber) {
            $order = OrderSetor::with('mitra')->where('order_number', $orderNumber)->first();
            if ($order && ! $order->isMitra($user)) {
                return false;
            }
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan penolakan wajib diisi.',
            'alasan.min'      => 'Alasan penolakan minimal 5 karakter.',
            'alasan.max'      => 'Alasan penolakan maksimal 500 karakter.',
        ];
    }
}
