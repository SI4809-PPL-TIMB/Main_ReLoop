<?php

namespace App\Http\Requests;

use App\Models\OrderSetor;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 9.2.2 · Validasi jadwal penjemputan order setor metode Jemput (PPLTIMB-189).
 */
class JadwalPenjemputanRequest extends FormRequest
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
            'tanggal'        => ['required', 'date', 'after_or_equal:today'],
            'jam_mulai'      => ['required', 'date_format:H:i'],
            'jam_selesai'    => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'catatan_jemput' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'tanggal.required'        => 'Tanggal penjemputan wajib diisi.',
            'tanggal.date'            => 'Format tanggal penjemputan tidak valid.',
            'tanggal.after_or_equal'  => 'Tanggal penjemputan tidak boleh sebelum hari ini.',
            'jam_mulai.required'      => 'Jam mulai penjemputan wajib diisi.',
            'jam_mulai.date_format'   => 'Format jam mulai harus HH:MM (mis. 14:00).',
            'jam_selesai.required'    => 'Jam selesai penjemputan wajib diisi.',
            'jam_selesai.date_format' => 'Format jam selesai harus HH:MM (mis. 17:00).',
            'jam_selesai.after'       => 'Jam selesai harus lebih akhir dari jam mulai.',
            'catatan_jemput.max'      => 'Catatan penjemputan maksimal 255 karakter.',
        ];
    }
}
