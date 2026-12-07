@php
    $rupiah = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $tabs = ['berjalan' => 'Berjalan', 'riwayat' => 'Riwayat', 'draft' => 'Draft'];
    $filter = isset($mitra) && $mitra
        ? ($filterPengepul ?? [])
        : ['belanja' => 'Belanja', 'jual' => 'Jualan', 'setor' => 'Setor'];
    $url = fn ($t, $ff) => route('aktivitas', array_filter(['tab' => $t, 'f' => $ff]));
    $label = fn ($tgl) => $tgl->isToday() ? 'Hari ini' : ($tgl->isYesterday() ? 'Kemarin' : $tgl->locale('id')->translatedFormat('j M'));
    $ilustrasi = function ($listing) {
        $slug = $listing?->category?->slug;
        return asset('assets/illust/categories/'.(file_exists(public_path("assets/illust/categories/{$slug}.png")) ? $slug : 'perabot').'.png');
    };
    $ikonOrang = '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>';
    $ikonCek = '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>';
    $ikonJam = '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>';
    $ikonX = '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>';
    // [teks status, ikon, kelas warna, label tombol, tautan] per status pesanan
    $status = function ($o, $jenis) use ($ikonCek, $ikonJam, $ikonX) {
        return match ($o->status) {
            \App\Models\Order::STATUS_MENUNGGU_BAYAR => ['Menunggu pembayaran', $ikonJam, 'text-amber-600', $jenis === 'belanja' ? 'Bayar' : 'Detail', $jenis === 'belanja' ? route('order.status', $o->order_number) : route('order.show', $o->order_number)],
            \App\Models\Order::STATUS_DIBAYAR => [$jenis === 'belanja' ? 'Dibayar, menunggu serah terima' : 'Dibayar, siap diserahkan', $ikonJam, 'text-amber-600', 'Detail', route('order.show', $o->order_number)],
            \App\Models\Order::STATUS_DISERAHKAN => [$jenis === 'belanja' ? 'Diserahkan penjual' : 'Diserahkan, menunggu konfirmasi pembeli', $ikonCek, 'text-slate-600', $jenis === 'belanja' ? 'Konfirmasi' : 'Detail', route('order.show', $o->order_number)],
            \App\Models\Order::STATUS_SELESAI => ['Pesanan selesai', $ikonCek, 'text-slate-600', 'Lihat', route('order.show', $o->order_number)],
            default => ['Pesanan dibatalkan', $ikonX, 'text-slate-600', 'Lihat', route('order.show', $o->order_number)],
        };
    };
@endphp
<x-app-layout title="Reloop · Aktivitas" nav="list" bodyClass="bg-[#e9ebe8]">
    <header class="px-4 pt-5">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">Aktivitas</h1>
            <div class="flex items-center gap-2">
                <x-notification-bell size="sm" />
                @if (auth()->user()->role !== 'admin')
                <a href="{{ route('streak') }}" class="grid size-9 place-items-center rounded-full border border-slate-200" aria-label="Streak dan level">
                    <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v4l3 2"/></svg>
                </a>
                @endif
            </div>
        </div>

        <div role="tablist" class="mt-4 grid grid-cols-3 border-b border-slate-200 text-center text-sm font-medium">
            @foreach ($tabs as $k => $nama)
                <a role="tab" href="{{ $url($k, $f) }}" aria-selected="{{ $tab === $k ? 'true' : 'false' }}"
                   class="py-3 {{ $tab === $k ? 'border-b-2 border-ink font-semibold text-ink' : 'text-slate-500' }}">{{ $nama }}</a>
            @endforeach
        </div>

        <div class="no-scrollbar -mx-4 mt-4 flex gap-2 overflow-x-auto px-4 text-sm font-medium">
            @foreach ($filter as $k => $nama)
                <a href="{{ $url($tab, $f === $k ? null : $k) }}" class="shrink-0 rounded-full px-4 py-2 {{ $f === $k ? 'bg-ink text-white' : 'bg-slate-100' }}">{{ $nama }}</a>
            @endforeach
        </div>

        @if (! isset($mitra) && $f === 'setor')
            @php
                $subStatus = $tab === 'berjalan'
                    ? ['' => 'Semua', 'menunggu' => 'Menunggu', 'diterima' => 'Diterima', 'ditimbang' => 'Ditimbang']
                    : ['' => 'Semua', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'];
                $aktifSub = $statusSetor ?? '';
            @endphp
            <div class="no-scrollbar -mx-4 mt-2.5 flex gap-1.5 overflow-x-auto px-4 text-xs font-semibold">
                @foreach ($subStatus as $sk => $snama)
                    <a href="{{ route('aktivitas', array_filter(['tab' => $tab, 'f' => 'setor', 'status_setor' => $sk ?: null])) }}"
                       class="shrink-0 rounded-full px-3 py-1.5 {{ $aktifSub === $sk ? 'bg-loop-soft text-loop-dark ring-1 ring-loop-dark/30' : 'border border-slate-200 text-slate-600' }}">{{ $snama }}</a>
                @endforeach
            </div>
        @endif

        @if (auth()->user()->role !== 'admin')
        <a href="{{ route('streak') }}" class="mt-3 flex items-center justify-between rounded-xl border border-slate-200 px-4 py-3 text-sm font-medium">
            <span class="flex items-center gap-2">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10h18"/></svg>
                Streak, badge, dan level
            </span>
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
        </a>
        @endif
    </header>

    <main class="pb-28">
        @forelse ($grup as $tgl => $baris)
            <h2 class="mt-3 px-4 py-2 text-xs font-medium text-slate-500">{{ $label($baris->first()['waktu']) }}, {{ $baris->first()['waktu']->format('H.i') }}</h2>
            <ul class="space-y-3 px-4">
                @foreach ($baris as $b)
                    @if ($b['jenis'] === 'draft')
                        @php $l = $b['listing']; @endphp
                        <li class="rounded-2xl border border-slate-200 p-4">
                            <div class="flex gap-3">
                                <img src="{{ $ilustrasi($l) }}" class="size-12 shrink-0 rounded-lg object-contain" width="48" height="48" alt="">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <p class="truncate font-semibold">{{ $l->title ?: 'Tanpa judul' }}</p>
                                    <p class="text-xs text-slate-500">Draft listing{{ $l->price ? '' : ' · harga belum diisi' }}</p>
                                </div>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3">
                                <form method="POST" action="{{ route('barang.destroy', $l) }}" onsubmit="return confirm('Hapus draft ini?')">
                                    @csrf @method('DELETE')
                                    <button data-loading-text="Menghapus…" class="text-sm font-semibold text-red-500">Hapus</button>
                                </form>
                                <a href="{{ route('barang.edit', $l) }}" class="rounded-full bg-ink px-5 py-2 text-sm font-semibold text-white">Lanjutkan</a>
                            </div>
                        </li>
                    @elseif ($b['jenis'] === 'setor')
                        @php
                            $s = $b['order_setor'];
                            $teksStatus = match($s->status) {
                                \App\Models\OrderSetor::STATUS_MENUNGGU => 'Menunggu konfirmasi',
                                \App\Models\OrderSetor::STATUS_DITERIMA => 'Diterima pengepul',
                                \App\Models\OrderSetor::STATUS_DITIMBANG => 'Sedang ditimbang',
                                \App\Models\OrderSetor::STATUS_SELESAI => 'Setoran selesai',
                                default => 'Setoran dibatalkan',
                            };
                            $warnaStatus = match($s->status) {
                                \App\Models\OrderSetor::STATUS_MENUNGGU, \App\Models\OrderSetor::STATUS_DITERIMA, \App\Models\OrderSetor::STATUS_DITIMBANG => 'text-amber-600',
                                \App\Models\OrderSetor::STATUS_SELESAI => 'text-brand-700',
                                default => 'text-slate-500',
                            };
                            $ikonStatus = match($s->status) {
                                \App\Models\OrderSetor::STATUS_SELESAI => $ikonCek,
                                \App\Models\OrderSetor::STATUS_DIBATALKAN => $ikonX,
                                default => $ikonJam,
                            };
                            $slug = $s->category?->slug;
                            $hasImg = $slug && file_exists(public_path('assets/illust/categories/'.$slug.'.png'));
                        @endphp
                        <li class="rounded-2xl border border-slate-200 p-4">
                            <div class="flex gap-3">
                                @if ($hasImg)
                                    <img src="{{ asset('assets/illust/categories/'.$slug.'.png') }}" class="size-12 shrink-0 rounded-lg bg-slate-50 p-1 object-contain" width="48" height="48" alt="">
                                @else
                                    <span class="grid size-12 shrink-0 place-items-center rounded-lg bg-loop-soft text-lg">♻️</span>
                                @endif
                                <div class="min-w-0 flex-1 space-y-1">
                                    <p class="truncate font-semibold">Setor {{ $s->category?->name }} · {{ $s->perkiraan_berat }} kg</p>
                                    <p class="flex items-center gap-1.5 text-xs {{ $warnaStatus }}"><svg class="size-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">{!! $ikonStatus !!}</svg>{{ $teksStatus }}</p>
                                    <p class="flex items-center gap-1.5 text-xs text-slate-500"><svg class="size-3 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">{!! $ikonOrang !!}</svg>Mitra: {{ $s->mitra?->nama_usaha }}</p>
                                </div>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3">
                                <div>
                                    <p class="font-semibold">{{ $rupiah($s->total_final ?: $s->total_estimasi) }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $s->metodeLabel() }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if ($s->status === \App\Models\OrderSetor::STATUS_SELESAI)
                                        @if ($s->review)
                                            <span class="rounded-full bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-700">★ {{ $s->review->rating }} · Dirating</span>
                                        @else
                                            <button type="button"
                                                    onclick="bukaDialogRating('{{ route('setor.rating.store', $s->order_number) }}', '{{ addslashes($s->mitra?->nama_usaha ?? 'Pengepul') }}')"
                                                    class="rounded-full border border-ink px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50">
                                                ★ Beri Rating
                                            </button>
                                        @endif
                                    @endif
                                    <a href="{{ route('setor.show', $s->order_number) }}" class="rounded-full bg-ink px-5 py-2 text-sm font-semibold text-white">Detail</a>
                                </div>
                            </div>
                        </li>
                    @elseif ($b['jenis'] === 'setor_masuk')
                        @php
                            $s = $b['order_setor'];
                            $teksStatus = match($s->status) {
                                \App\Models\OrderSetor::STATUS_MENUNGGU => 'Menunggu konfirmasi',
                                \App\Models\OrderSetor::STATUS_DITERIMA => 'Diterima · Siap diproses',
                                \App\Models\OrderSetor::STATUS_DITIMBANG => 'Ditimbang & dibayar',
                                \App\Models\OrderSetor::STATUS_SELESAI => 'Setoran selesai',
                                \App\Models\OrderSetor::STATUS_DITOLAK => 'Order ditolak',
                                default => 'Dibatalkan penyetor',
                            };
                            $warnaStatus = match($s->status) {
                                \App\Models\OrderSetor::STATUS_MENUNGGU => 'text-amber-600',
                                \App\Models\OrderSetor::STATUS_DITERIMA, \App\Models\OrderSetor::STATUS_DITIMBANG, \App\Models\OrderSetor::STATUS_SELESAI => 'text-brand-700',
                                \App\Models\OrderSetor::STATUS_DITOLAK => 'text-red-600',
                                default => 'text-slate-500',
                            };
                            $ikonStatus = match($s->status) {
                                \App\Models\OrderSetor::STATUS_SELESAI => $ikonCek,
                                \App\Models\OrderSetor::STATUS_DIBATALKAN, \App\Models\OrderSetor::STATUS_DITOLAK => $ikonX,
                                default => $ikonJam,
                            };
                            $slug = $s->category?->slug;
                            $hasImg = $slug && file_exists(public_path('assets/illust/categories/'.$slug.'.png'));
                            $berjalanMitra = in_array($s->status, [\App\Models\OrderSetor::STATUS_MENUNGGU, \App\Models\OrderSetor::STATUS_DITERIMA, \App\Models\OrderSetor::STATUS_DITIMBANG], true);
                        @endphp
                        <li class="rounded-2xl border border-slate-200 p-4">
                            <div class="flex gap-3">
                                @if ($hasImg)
                                    <img src="{{ asset('assets/illust/categories/'.$slug.'.png') }}" class="size-12 shrink-0 rounded-lg bg-slate-50 p-1 object-contain" width="48" height="48" alt="">
                                @else
                                    <span class="grid size-12 shrink-0 place-items-center rounded-lg bg-loop-soft text-lg">♻️</span>
                                @endif
                                <div class="min-w-0 flex-1 space-y-1">
                                    <p class="truncate font-semibold">Setor {{ $s->category?->name }} · {{ $s->berat_aktual ?: $s->perkiraan_berat }} kg</p>
                                    <p class="flex items-center gap-1.5 text-xs {{ $warnaStatus }}"><svg class="size-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">{!! $ikonStatus !!}</svg>{{ $teksStatus }}</p>
                                    <p class="flex items-center gap-1.5 text-xs text-slate-500"><svg class="size-3 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">{!! $ikonOrang !!}</svg>Penyetor: {{ $s->user?->name }}</p>
                                </div>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3">
                                <div>
                                    <p class="font-semibold">{{ $rupiah($s->total_final ?: $s->total_estimasi) }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $s->metodeLabel() }}</p>
                                </div>
                                <a href="{{ route('mitra.order-setor.show', $s->order_number) }}" class="rounded-full bg-ink px-5 py-2 text-sm font-semibold text-white">{{ $berjalanMitra ? 'Proses' : 'Detail' }}</a>
                            </div>
                        </li>
                    @else
                        @php
                            $o = $b['order'];
                            [$teks, $ikon, $warna, $tombol, $href] = $status($o, $b['jenis']);
                            $lawan = $b['jenis'] === 'belanja' ? $o->seller : $o->buyer;
                        @endphp
                        <li class="rounded-2xl border border-slate-200 p-4">
                            <div class="flex gap-3">
                                <img src="{{ $ilustrasi($o->listing) }}" class="size-12 shrink-0 rounded-lg object-contain" width="48" height="48" alt="">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <p class="truncate font-semibold">{{ $o->listing?->title }}</p>
                                    <p class="flex items-center gap-1.5 text-xs {{ $warna }}"><svg class="size-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">{!! $ikon !!}</svg>{{ $teks }}</p>
                                    <p class="flex items-center gap-1.5 text-xs text-slate-500"><svg class="size-3 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">{!! $ikonOrang !!}</svg>{{ $b['jenis'] === 'belanja' ? '' : 'Pembeli: ' }}{{ $lawan?->name }}</p>
                                </div>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3">
                                <p class="font-semibold">{{ $rupiah($o->agreed_price) }}</p>
                                <a href="{{ $href }}" class="rounded-full bg-ink px-5 py-2 text-sm font-semibold text-white">{{ $tombol }}</a>
                            </div>
                        </li>
                    @endif
                @endforeach
            </ul>
        @empty
            <div class="flex min-h-[calc(100dvh-270px)] flex-col items-center justify-center px-6 text-center">
                @if (isset($mitra) && $mitra)
                    <p class="text-base font-semibold">Belum ada order setor di sini</p>
                    <p class="mt-1 text-sm text-slate-500">Order setoran masuk akan muncul di sini sesuai statusnya.</p>
                @else
                    <p class="text-base font-semibold">{{ $f === 'setor' ? 'Setor belum tersedia' : 'Belum ada aktivitas di sini' }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ $f === 'setor' ? 'Belum ada riwayat setor sampah aktif.' : 'Belanja barang bekas atau jual barangmu, aktivitasmu muncul di sini.' }}</p>
                    <a href="{{ $f === 'setor' ? route('pengepul.index') : route('cari') }}" class="mt-5 inline-block rounded-full bg-ink px-6 py-3 text-sm font-semibold text-white">{{ $f === 'setor' ? 'Cari mitra pengepul' : 'Mulai jelajah' }}</a>
                @endif
            </div>
        @endforelse
    </main>

    {{-- Dialog Rating Pengepul (9.4.3 · PPLTIMB-206) --}}
    <dialog id="dlg-rating-mitra" class="m-auto w-[min(92vw,380px)] rounded-3xl p-0 backdrop:bg-black/40">
        <form id="form-rating-mitra" method="POST" action="" class="space-y-4 p-6">
            @csrf
            <div class="text-center">
                <h2 class="text-lg font-bold text-ink">Beri Rating Pengepul</h2>
                <p id="rating-mitra-nama" class="mt-0.5 text-xs text-slate-500"></p>
            </div>

            <input type="hidden" name="rating" id="rating-mitra-val" value="5" required>
            <div class="flex justify-center gap-2 py-2" id="star-picker-mitra">
                @for ($i = 1; $i <= 5; $i++)
                    <button type="button" data-star="{{ $i }}" class="text-3xl text-amber-400 transition hover:scale-110" aria-label="{{ $i }} bintang">★</button>
                @endfor
            </div>

            <label class="block">
                <span class="text-xs font-semibold text-slate-600">Ulasan untuk pengepul (opsional)</span>
                <textarea name="body" rows="3" maxlength="500" placeholder="Penjemputan tepat waktu, timbangan jujur..."
                          class="mt-1.5 w-full rounded-xl border border-slate-200 p-3 text-xs outline-none focus:border-ink"></textarea>
            </label>

            <div class="grid gap-2">
                <button type="submit" class="w-full rounded-full bg-ink py-3 text-sm font-semibold text-white">Kirim Rating</button>
                <button type="button" onclick="document.getElementById('dlg-rating-mitra').close()"
                        class="w-full rounded-full border border-slate-200 py-3 text-sm font-semibold text-slate-600">Batal</button>
            </div>
        </form>
    </dialog>

    @push('scripts')
    <script>
        function bukaDialogRating(actionUrl, namaMitra) {
            const dlg = document.getElementById('dlg-rating-mitra');
            document.getElementById('form-rating-mitra').action = actionUrl;
            document.getElementById('rating-mitra-nama').textContent = namaMitra;
            setBintangMitra(5);
            dlg.showModal();
        }
        function setBintangMitra(val) {
            document.getElementById('rating-mitra-val').value = val;
            document.querySelectorAll('#star-picker-mitra button').forEach(function (btn) {
                const s = Number(btn.dataset.star);
                btn.classList.toggle('text-amber-400', s <= val);
                btn.classList.toggle('text-slate-300', s > val);
            });
        }
        document.querySelectorAll('#star-picker-mitra button').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setBintangMitra(Number(btn.dataset.star));
            });
        });
    </script>
    @endpush
</x-app-layout>
