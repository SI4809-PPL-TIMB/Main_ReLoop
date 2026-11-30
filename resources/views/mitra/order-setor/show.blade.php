@component('layouts.app', ['title' => 'ReLoop · Detail Order #'.$order->order_number, 'bodyClass' => 'bg-[#e9ebe8]'])
    <livewire:proses-order-setor :order="$order" :aksi="request()->query('aksi')" />
@endcomponent
