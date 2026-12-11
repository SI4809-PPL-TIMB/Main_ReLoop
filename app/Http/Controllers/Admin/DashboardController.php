<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 11.3 · Dashboard admin: statistik transaksi, komisi, setoran, pengguna, dan ekspor CSV.
 * Hak akses dibatasi ketat hanya untuk peran Admin melalui middleware peran:admin.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly AdminDashboardService $dashboardService
    ) {}

    /**
     * Tampilkan halaman dashboard statistik admin dengan dukungan filter rentang tanggal.
     */
    public function index(Request $request): View
    {
        $validated = $this->validateFilter($request);
        $filter = $this->dashboardService->resolveFilter($validated);

        return view('admin.dashboard', [
            'stats'   => $this->dashboardService->getStatistics($filter),
            'terbaru' => $this->dashboardService->getRecentActivities($filter),
            'presets' => AdminDashboardService::PRESET_RENTANG,
        ]);
    }

    /**
     * API JSON statistik dashboard admin untuk kebutuhan integrasi/AJAX.
     */
    public function stats(Request $request): JsonResponse
    {
        $validated = $this->validateFilter($request);
        $filter = $this->dashboardService->resolveFilter($validated);

        return response()->json([
            'data' => $this->dashboardService->getStatistics($filter),
        ]);
    }

    /**
     * Ekspor laporan statistik, pesanan, dan setoran ke format CSV mengikuti filter tanggal aktif.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'rentang' => ['nullable', 'in:semua,7hari,30hari,bulan_ini,kustom'],
            'dari'    => ['nullable', 'date'],
            'sampai'  => array_values(array_filter([
                'nullable',
                'date',
                $request->filled('dari') ? 'after_or_equal:dari' : null,
            ])),
            'bagian'  => ['nullable', 'in:lengkap,ringkasan,pesanan,setoran'],
        ], [
            'dari.date'             => 'Format tanggal awal tidak valid.',
            'sampai.date'           => 'Format tanggal akhir tidak valid.',
            'sampai.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
            'bagian.in'             => 'Pilihan bagian laporan CSV tidak valid.',
        ]);

        $filter = $this->dashboardService->resolveFilter($validated);
        $bagian = (string) ($validated['bagian'] ?? 'lengkap');

        return $this->dashboardService->streamCsv($filter, $bagian);
    }

    private function validateFilter(Request $request): array
    {
        return $request->validate([
            'rentang' => ['nullable', 'in:semua,7hari,30hari,bulan_ini,kustom'],
            'dari'    => ['nullable', 'date'],
            'sampai'  => array_values(array_filter([
                'nullable',
                'date',
                $request->filled('dari') ? 'after_or_equal:dari' : null,
            ])),
        ], [
            'rentang.in'            => 'Preset rentang tanggal tidak valid.',
            'dari.date'             => 'Format tanggal awal tidak valid.',
            'sampai.date'           => 'Format tanggal akhir tidak valid.',
            'sampai.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
        ]);
    }
}
