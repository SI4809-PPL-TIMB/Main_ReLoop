@component('layouts.app', ['title' => 'ReLoop · Dashboard Pengepul', 'bodyClass' => 'bg-[#e9ebe8]'])
    <livewire:dashboard-pengepul
        :mitra="$mitra"
        :status="$filter['status'] ?: 'semua'"
        :metode="$filter['metode'] ?: 'semua'"
        :cari="$filter['q'] ?? ''"
    />
@endcomponent
