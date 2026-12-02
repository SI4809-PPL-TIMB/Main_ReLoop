<?php

namespace App\Http\Requests;

use App\Models\OrderSetor;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 9.2.2 · Validasi input berat aktual dan pembayaran order setor (PPLTIMB-189).
 */
class TimbangOrderSetorRequest extends FormRequest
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
            'berat_aktual'    => ['required', 'numeric', 'min:0.1', 'max:5000'],
            'metode_bayar'    => ['nullable', 'string', 'in:tunai,transfer'],
            'catatan_timbang' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'berat_aktual.required' => 'Berat aktual hasil timbangan wajib diisi.',
            'berat_aktual.numeric'  => 'Berat aktual harus berupa angka.',
            'berat_aktual.min'      => 'Berat aktual minimal 0,1 kg.',
            'berat_aktual.max'      => 'Berat aktual maksimal 5.000 kg.',
            'metode_bayar.in'       => 'Metode pembayaran harus tunai atau transfer.',
            'catatan_timbang.max'   => 'Catatan penimbangan maksimal 255 karakter.',
        ];
    }
}
