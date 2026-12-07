<?php

namespace App\Http\Controllers;

use App\Models\MitraReview;
use App\Models\OrderSetor;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 9.4.2 · Backend Riwayat Setoran & Rating Pengepul (PPLTIMB-205).
 */
class MitraReviewController extends Controller
{
    /**
     * Simpan rating & ulasan untuk order setoran yang sudah selesai (1x per setoran).
     */
    public function store(Request $request, string $orderNumber): RedirectResponse
    {
        $order = OrderSetor::with('mitra.user')
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $userId = $request->user()->id;

        if (! $order->isCustomer($userId)) {
            abort(403, 'Hanya customer pemilik setoran yang dapat memberikan rating.');
        }

        if ($order->status !== OrderSetor::STATUS_SELESAI) {
            return back()->with('error', 'Rating hanya dapat diberikan setelah setoran selesai.');
        }

        $sudahDirating = MitraReview::where('order_setor_id', $order->id)
            ->where('reviewer_id', $userId)
            ->exists();

        if ($sudahDirating) {
            return back()->with('info', 'Kamu sudah memberikan rating untuk setoran ini.');
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'body'   => ['nullable', 'string', 'max:500'],
        ], [
            'rating.required' => 'Pilih rating bintang 1 sampai 5.',
            'rating.min'      => 'Rating minimal 1 bintang.',
            'rating.max'      => 'Rating maksimal 5 bintang.',
            'body.max'        => 'Ulasan maksimal 500 karakter.',
        ]);

        DB::transaction(function () use ($order, $userId, $validated) {
            MitraReview::create([
                'order_setor_id' => $order->id,
                'mitra_id'       => $order->mitra_id,
                'reviewer_id'    => $userId,
                'rating'         => (int) $validated['rating'],
                'body'           => $validated['body'] ?? null,
            ]);

            $stats = MitraReview::where('mitra_id', $order->mitra_id)
                ->selectRaw('COUNT(*) as total, AVG(rating) as rata')
                ->first();

            if ($order->mitra?->user_id) {
                Profile::updateOrCreate(
                    ['user_id' => $order->mitra->user_id],
                    [
                        'avg_rating'   => round((float) ($stats->rata ?? 0), 2),
                        'review_count' => (int) ($stats->total ?? 0),
                    ]
                );
            }
        });

        return back()->with('sukses', 'Terima kasih! Rating untuk pengepul berhasil disimpan.');
    }
}
