<x-app-layout title="Reloop · Streak, Badge, Level" nav="list">
  <!-- (h) Streak, badge, level -->
  <header class="sticky top-0 z-20 flex items-center gap-3 bg-white px-4 py-4">
    <a href="{{ route('aktivitas') }}" aria-label="Kembali" class="grid size-10 place-items-center rounded-full border border-slate-200">
      <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
    </a>
    <h1 class="text-xl font-bold">Streak & Level</h1>
  </header>

  <main class="space-y-4 px-4">
    <!-- Streak -->
    <section data-state="{{ $broken ? 'putus' : 'ok' }}" class="overflow-hidden rounded-2xl border border-slate-200 bg-gradient-to-r {{ $broken ? 'from-orange-50' : 'from-loop-soft' }} via-white to-white p-4">
      <div class="flex items-center gap-4">
        <img src="/assets/illust/onboarding/streak-level.png" alt="" class="size-20 shrink-0 object-contain {{ $broken ? 'grayscale opacity-60' : '' }}" width="80" height="80">
        <div>
          <p class="text-xs font-semibold uppercase tracking-wide {{ $broken ? 'text-orange-500' : 'text-loop-dark' }}">{{ $broken ? 'Streak terputus' : 'Streak harian' }}</p>
          <p class="text-5xl font-bold leading-none">{{ $streak }} <span class="text-lg font-semibold text-slate-500">hari</span></p>
          <p class="mt-1 text-xs text-slate-500">Terpanjang: {{ $best }} hari</p>
        </div>
      </div>
      <p class="mt-3 text-sm text-slate-600">{{ $broken ? 'Kemarin belum ada aktivitas sah, jadi streak-mu mulai dari nol lagi. Yuk mulai hari ini: satu setoran, pesanan selesai, atau barang baru sudah cukup.' : ($doneToday ? 'Aktivitas hari ini sudah selesai. Lanjutkan besok untuk menjaga streak-mu.' : 'Belum ada aktivitas hari ini. Satu aktivitas sah sebelum 23.59 WIB menjaga streak-mu.') }}</p>

      <ol aria-label="Aktivitas minggu ini" class="mt-4 grid grid-cols-7 gap-1.5 text-center text-[10px] font-medium text-slate-400">
        @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $offset => $day)
          @php
            $date = $today->copy()->startOfWeek()->addDays($offset);
            $checked = $days->contains($date->toDateString());
            $isToday = $date->isSameDay($today);
          @endphp
          <li class="{{ $isToday ? 'text-ink' : '' }}"><span class="mb-1 grid aspect-square place-items-center rounded-lg {{ $checked ? 'bg-ink text-white' : ($isToday ? 'border-2 border-dashed border-slate-400 bg-white' : 'bg-slate-100 text-slate-300') }}">{{ $checked ? '✓' : ($isToday ? '?' : ($date->lt($today) ? '✕' : '')) }}</span>{{ $isToday ? 'Hari ini' : $day }}</li>
        @endforeach
      </ol>

      <div class="mt-4 grid grid-cols-2 gap-2">
        <a href="{{ route('barang.create') }}" class="rounded-full bg-ink py-3 text-center text-sm font-semibold text-white">Pasang barang</a>
        <a href="{{ route('pengepul.sementara') }}" class="rounded-full border border-slate-300 bg-white py-3 text-center text-sm font-semibold">Setor sampah</a>
      </div>
    </section>

    <!-- Level -->
    <section class="rounded-2xl border border-slate-200 p-4">
      <div class="flex items-center justify-between">
        <div><p class="text-xs text-slate-500">Level kamu</p><p class="text-xl font-bold">Level {{ $level }}</p></div>
        <div class="text-right"><p class="text-xs text-slate-500">Poin</p><p class="text-xl font-bold">{{ number_format($points, 0, ',', '.') }}</p></div>
      </div>
      <div role="progressbar" aria-label="Progres menuju Level {{ $level + 1 }}" aria-valuemin="0" aria-valuemax="{{ $goal }}" aria-valuenow="{{ $progress }}" class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-loop" style="width: {{ $progress / $goal * 100 }}%"></div></div>
      <p class="mt-2 text-xs text-slate-500">{{ $progress }}/{{ $goal }} aktivitas · {{ $goal - $progress }} aktivitas lagi ke Level {{ $level + 1 }}</p>
    </section>

    <!-- Badge -->
    <section>
      <h2 class="text-lg font-bold">Badge</h2>
      <div class="mt-3 grid grid-cols-3 gap-2 text-center text-xs">
        @foreach ($badges as [$name, $image, $target, $count, $description])
          <button type="button" data-open="badge" data-goal="{{ $target }}" data-syarat="{{ $description }}" class="rounded-2xl border {{ $count >= $target ? 'border-ink' : 'border-slate-200' }} p-3">
            <img src="{{ asset('assets/illust/badges/'.$image.'.png') }}" alt="" width="48" height="48" class="mx-auto size-12 object-contain {{ $count < $target ? 'opacity-50' : '' }}">
            <p class="mt-2 font-semibold">{{ $name }}</p>
            @if ($count >= $target)
              <p class="text-[10px] font-semibold text-brand-600">Didapat</p>
            @else
              <div class="mx-auto mt-1 h-1.5 w-12 overflow-hidden rounded-full bg-slate-100"><div data-bar class="h-full rounded-full bg-loop" style="width: {{ min(100, $count / $target * 100) }}%"></div></div>
              <p data-prog class="mt-0.5 text-[10px] text-slate-400">{{ $count }}/{{ $target }}</p>
            @endif
          </button>
        @endforeach
      </div>
    </section>

    <!-- Aturan -->
    <section class="rounded-2xl border border-slate-200 p-4 text-sm">
      <h2 class="font-bold">Apa yang dihitung?</h2>
      <ul class="mt-2 divide-y divide-slate-100">
@if ($rules->order_completed)
        <li class="flex items-center gap-2 py-2"><svg class="size-4 shrink-0 text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="m5 12 5 5 9-10"/></svg>Pesanan barang bekas selesai (beli atau jual)</li>
@endif
@if ($rules->deposit_completed)
        <li class="flex items-center gap-2 py-2"><svg class="size-4 shrink-0 text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="m5 12 5 5 9-10"/></svg>Setoran daur ulang selesai</li>
@endif
@if ($rules->listing_published)
        <li class="flex items-center gap-2 py-2"><svg class="size-4 shrink-0 text-brand-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="m5 12 5 5 9-10"/></svg>Pasang barang baru (maks. sekali sehari)</li>
@endif
        <li class="flex items-center gap-2 py-2 text-slate-400"><span class="w-4 shrink-0 text-center">–</span>Login dan chat tidak dihitung</li>
      </ul>
      <div class="mt-2 space-y-2 rounded-lg bg-slate-50 p-3 text-xs text-slate-500">
        <p>Streak bertambah maksimal satu kali per hari, meskipun kamu menyelesaikan beberapa aktivitas. Pergantian hari mengikuti WIB.</p>
        <p>Terlewat satu hari tanpa aktivitas sah, streak kembali ke nol. Aktivitas berikutnya memulai streak dari satu.</p>
        <p>Setiap {{ $goal }} hari aktif tercatat menaikkan satu level. Poin dan badge tidak bisa ditukar uang.</p>
      </div>
    </section>
  </main>

  <!-- Sheet detail badge (diisi dari badge yang diketuk) -->
  <dialog id="badge" aria-labelledby="badge-nama" aria-describedby="badge-syarat" class="m-0 mt-auto w-full max-w-[420px] rounded-t-3xl p-0 sm:mx-auto">
    <div class="p-5 text-center">
      <div class="mx-auto mb-4 h-1 w-10 rounded-full bg-slate-200"></div>
      <img id="badge-image" src="/assets/illust/badges/streak-7.png" alt="" width="80" height="80" class="mx-auto size-20 object-contain">
      <h2 id="badge-nama" class="mt-3 text-lg font-bold">Badge</h2>
      <p id="badge-syarat" class="mt-1 text-sm text-slate-500"></p>
      <div class="mx-auto mt-4 h-2 w-48 overflow-hidden rounded-full bg-slate-100"><div id="badge-bar" class="h-full rounded-full bg-loop"></div></div>
      <p id="badge-prog" class="mt-1.5 text-xs font-semibold text-slate-500"></p>
      <p class="mt-4 rounded-lg bg-slate-50 p-3 text-xs text-slate-500">Badge hanya penanda pencapaian, tidak bisa ditukar uang.</p>
      <button type="button" data-close class="mt-4 w-full rounded-full bg-ink py-3.5 font-semibold text-white">Oke</button>
    </div>
  </dialog>


<script>
document.querySelectorAll('[data-syarat]').forEach(button => button.addEventListener('click', () => {
 const dialog = document.getElementById('badge');
 document.getElementById('badge-image').src = button.querySelector('img').src;
 document.getElementById('badge-nama').textContent = button.querySelector('p').textContent;
 document.getElementById('badge-syarat').textContent = button.dataset.syarat;
 const progress = button.querySelector('[data-prog]');
 document.getElementById('badge-prog').textContent = progress ? 'Progres ' + progress.textContent : 'Sudah didapat';
 document.getElementById('badge-bar').style.width = progress ? button.querySelector('[data-bar]').style.width : '100%';
 dialog.showModal();
}));
document.querySelector('#badge [data-close]').addEventListener('click', () => document.getElementById('badge').close());
</script>
</x-app-layout>
