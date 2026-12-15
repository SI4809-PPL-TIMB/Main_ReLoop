<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\Order;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 11.1.2 — Controller Laporan untuk Pengguna (PPLTIMB-152).
 */
class ReportController extends Controller
{
    /**
     * Tampilkan riwayat laporan milik pengguna login.
     */
    public function index(Request $request): View
    {
        $reports = Report::with(['resolver'])
            ->where('reporter_id', $request->user()->id)
            ->latest()
            ->get();

        return view('lapor.index', compact('reports'));
    }

    /**
     * Tampilkan formulir dialog laporkan.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $type = $request->query('tipe'); // listing, user, order
        $id = $request->query('id');

        $target = null;
        if ($type === Report::TYPE_LISTING) {
            $target = Listing::with('user')->findOrFail($id);
        } elseif ($type === Report::TYPE_USER) {
            $target = User::findOrFail($id);
        } elseif ($type === Report::TYPE_ORDER) {
            $target = Order::with(['listing', 'seller', 'buyer'])->where('order_number', $id)->orWhere('id', $id)->firstOrFail();
        } else {
            return redirect()->back()->with('error', 'Tipe laporan tidak valid.');
        }

        // Cegah pengguna melihat form lagi jika sudah ada laporan berstatus pending
        $existingReport = Report::where('reporter_id', $request->user()->id)
            ->where('reportable_type', $type)
            ->where('reportable_id', $target->id)
            ->where('status', Report::STATUS_PENDING)
            ->first();

        if ($existingReport) {
            $label = match ($type) {
                Report::TYPE_LISTING => 'barang',
                Report::TYPE_USER    => 'pengguna',
                Report::TYPE_ORDER   => 'pesanan',
                default              => 'hal',
            };

            return redirect()->route('laporan.index')
                ->with('info', "Kamu sudah melaporkan {$label} ini. Laporanmu saat ini sedang dalam proses peninjauan oleh admin.");
        }

        return view('lapor.create', compact('type', 'target'));
    }

    /**
     * Simpan laporan baru dari pengguna.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'reportable_type' => ['required', 'in:listing,user,order'],
            'reportable_id'   => ['required', 'integer'],
            'reason'          => ['required', 'string', 'max:100'],
            'description'     => ['required', 'string', 'max:1000'],
        ], [
            'reason.required'      => 'Pilih alasan pelaporan.',
            'description.required' => 'Jelaskan keterangan atau kronologi kejadian.',
            'description.max'      => 'Keterangan maksimal 1000 karakter.',
        ]);

        $user = $request->user();

        // Cegah duplikasi laporan ganda saat masih pending
        $existingReport = Report::where('reporter_id', $user->id)
            ->where('reportable_type', $validated['reportable_type'])
            ->where('reportable_id', $validated['reportable_id'])
            ->where('status', Report::STATUS_PENDING)
            ->first();

        if ($existingReport) {
            return redirect()->route('laporan.index')
                ->with('info', 'Laporan kamu untuk hal ini sudah ada dan sedang dalam antrean peninjauan admin.');
        }

        // Validasi keberadaan target
        $tolak = $this->tolakTarget($validated, $user);
        if ($tolak !== null) {
            return $tolak;
        }

        Report::create([
            'reporter_id'     => $user->id,
            'reportable_type' => $validated['reportable_type'],
            'reportable_id'   => $validated['reportable_id'],
            'reason'          => $validated['reason'],
            'description'     => $validated['description'],
            'status'          => Report::STATUS_PENDING,
        ]);

        return redirect()->route('laporan.index')
            ->with('success', 'Laporan berhasil dikirim. Tim moderasi akan meninjau secepatnya.');
    }

    /**
     * Pastikan target laporan ada dan boleh dilaporkan; kembalikan respons penolakan bila tidak.
     */
    private function tolakTarget(array $validated, User $user): ?RedirectResponse
    {
        $type = $validated['reportable_type'];
        $id = $validated['reportable_id'];

        if ($type === Report::TYPE_LISTING) {
            if (Listing::findOrFail($id)->user_id === $user->id) {
                return back()->with('error', 'Tidak dapat melaporkan barang milik sendiri.');
            }
        } elseif ($type === Report::TYPE_USER) {
            if (User::findOrFail($id)->id === $user->id) {
                return back()->with('error', 'Tidak dapat melaporkan akun sendiri.');
            }
        } elseif ($type === Report::TYPE_ORDER) {
            $order = Order::findOrFail($id);
            abort_if(! $order->isBuyer($user->id) && ! $order->isSeller($user->id), 403, 'Hanya pihak yang bertransaksi yang dapat melaporkan pesanan ini.');
        }

        return null;
    }
}
