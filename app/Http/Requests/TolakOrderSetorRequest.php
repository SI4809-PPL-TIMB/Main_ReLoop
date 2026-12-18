<?php

namespace App\Http\Requests;

/**
 * 9.2.2 · Validasi penolakan order setor oleh pengepul (PPLTIMB-189).
 * Alasan penolakan wajib diisi.
 */
class TolakOrderSetorRequest extends MitraOrderSetorRequest
{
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
