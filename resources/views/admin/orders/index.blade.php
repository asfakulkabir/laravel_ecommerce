@extends('layouts.admin')

@section('title', 'Manage Orders - Outfitt')
@section('page_title', 'Orders')

@section('content')
@php
    use App\Models\Order;

    $ranges = [
        'today'      => 'Today',
        'yesterday'  => 'Yesterday',
        'last7'      => 'Last 7 days',
        'this_month' => 'This month',
        'last30'     => 'Last 30 days',
        'last_month' => 'Last month',
        'all'        => 'All',
    ];
    $tabs = [
        ''           => ['label' => 'All',        'icon' => '📋'],
        'processing' => ['label' => 'Processing', 'icon' => '🔷'],
        'shipped'    => ['label' => 'Shipped',    'icon' => '🚚'],
        'delivered'  => ['label' => 'Delivered',  'icon' => '✅'],
        'cancelled'  => ['label' => 'Cancelled',  'icon' => '❌'],
    ];
    $currentStatus = request('status', '');
    $totalCount    = $statusCounts->sum();

    $badge = [
        'processing' => 'bg-blue-500/10 text-blue-400 border-blue-500/30',
        'shipped'    => 'bg-purple-500/10 text-purple-400 border-purple-500/30',
        'delivered'  => 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
        'cancelled'  => 'bg-pink-500/10 text-pink-400 border-pink-500/30',
    ];
    $stripeColor = [
        'processing' => '#3b82f6',
        'shipped'    => '#a855f7',
        'delivered'  => '#10b981',
        'cancelled'  => '#ec4899',
    ];
    $keep = fn (array $extra) => route('admin.orders.index', array_filter(array_merge(
        ['range' => $range === 'all' ? null : $range, 'status' => $currentStatus, 'search' => request('search')],
        $extra
    ), fn ($v) => $v !== null && $v !== ''));
@endphp

<div class="space-y-4">

    <!-- Date range -->
    <div class="flex gap-2 overflow-x-auto pb-1">
        @foreach($ranges as $key => $label)
            <a href="{{ $keep(['range' => $key === 'all' ? null : $key]) }}"
               class="px-4 py-2 rounded-full border text-base font-bold whitespace-nowrap transition
                      {{ $range === $key ? 'bg-purple-600 border-purple-500 text-white shadow shadow-purple-500/30' : 'bg-slate-900/70 border-slate-700/50 text-slate-400 hover:text-white hover:border-slate-600' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    <!-- Status tabs + revenue -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex gap-2 overflow-x-auto pb-1">
            @foreach($tabs as $key => $tab)
                @php
                    $count  = $key === '' ? $totalCount : ($statusCounts[$key] ?? 0);
                    $active = (string) $currentStatus === (string) $key;
                @endphp
                <a href="{{ $keep(['status' => $key]) }}"
                   class="flex items-center gap-2 px-3 py-2 rounded-xl border text-base font-bold whitespace-nowrap transition
                          {{ $active ? 'bg-gradient-to-r from-purple-500/25 to-pink-500/15 border-purple-500/40 text-white' : 'bg-slate-900/70 border-slate-700/50 text-slate-400 hover:text-white hover:border-slate-600' }}">
                    <span>{{ $tab['icon'] }}</span>
                    <span>{{ $tab['label'] }}</span>
                    <span class="px-2 py-0.5 rounded-full text-sm {{ $active ? 'bg-white/15 text-white' : 'bg-slate-800 text-slate-300' }}">{{ $count }}</span>
                </a>
            @endforeach
        </div>
        <div class="text-base text-slate-400">
            Sales ({{ $ranges[$range] ?? 'All' }}, no cancelled):
            <span class="font-extrabold text-emerald-400 text-lg">৳{{ number_format($revenue, 0) }}</span>
        </div>
    </div>

    <!-- Search + import/export -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
        <form action="{{ route('admin.orders.index') }}" method="GET" class="flex items-center gap-2 flex-1 max-w-xl">
            @if($range !== 'all')<input type="hidden" name="range" value="{{ $range }}">@endif
            @if($currentStatus !== '')<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
            <div class="relative flex-1">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search order #, name, phone, address..."
                       class="w-full bg-slate-900/80 border border-slate-700/50 rounded-xl pl-10 pr-4 py-2 text-base text-slate-200 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-purple-500">
            </div>
            <button type="submit" class="px-4 py-2 bg-purple-600 hover:bg-purple-500 text-white rounded-xl text-base font-bold transition">Search</button>
            @if(request()->filled('search') || request()->filled('status') || $range !== 'all')
                <a href="{{ route('admin.orders.index') }}" class="text-base font-semibold text-pink-400 hover:underline whitespace-nowrap">Clear</a>
            @endif
        </form>

        <div class="flex items-center gap-2">
            <a href="{{ route('admin.orders.export-csv') }}"
               class="px-4 py-2 bg-blue-600/15 hover:bg-blue-600/25 text-blue-400 border border-blue-500/30 rounded-xl text-base font-bold transition whitespace-nowrap">⬇ Export CSV</a>
            <label class="px-4 py-2 bg-emerald-600/15 hover:bg-emerald-600/25 text-emerald-400 border border-emerald-500/30 rounded-xl text-base font-bold transition cursor-pointer whitespace-nowrap">
                ⬆ Import CSV
                <input type="file" accept=".csv,.txt" class="hidden" id="csvFileInput">
            </label>
        </div>
    </div>

    <form id="importForm" action="{{ route('admin.orders.import-csv') }}" method="POST" enctype="multipart/form-data" class="hidden">
        @csrf
        <input type="file" name="csv_file" id="csvFileInputHidden" accept=".csv,.txt">
    </form>

    <!-- Compact order rows -->
    <div class="bg-gradient-to-br from-slate-900 to-slate-950 border border-slate-800/60 rounded-2xl shadow-lg overflow-hidden">
        <div class="ord-head">
            <div>Order</div><div>Customer</div><div>Address</div><div>Items</div><div>Total</div><div>Status</div><div class="text-right">Actions</div>
        </div>

        @forelse($orders as $order)
            @php
                $deliveryCharge = $order->deliveryCharge;
                $chargeAmount   = $order->actualShippingCharge();
                $zoneName       = $deliveryCharge ? $deliveryCharge->zone : 'N/A';
                $normalized     = [];
                foreach ($order->items as $it) {
                    $isArr = is_array($it);
                    $img   = $isArr ? ($it['image'] ?? null) : null;
                    if (!$img && !$isArr && $it->product && $it->product->images->isNotEmpty()) {
                        $img = $it->product->images->where('is_featured', true)->first()?->image ?? $it->product->images->first()?->image;
                    }
                    $normalized[] = [
                        'name'  => $isArr ? ($it['name'] ?? '—') : $it->product_name,
                        'opt'   => $isArr ? ($it['variation_details'] ?? '') : ($it->variation_details ?? ''),
                        'qty'   => $isArr ? ($it['quantity'] ?? 1) : $it->quantity,
                        'price' => $isArr ? ($it['price'] ?? 0) : $it->price,
                        'image' => $img,
                    ];
                }
                $itemCount = collect($normalized)->sum('qty');
                $subtotal  = collect($normalized)->sum(fn ($i) => $i['price'] * $i['qty']);
            @endphp

            <div x-data="{ open: false }" class="ord-wrap" style="--stripe: {{ $stripeColor[$order->status] ?? '#475569' }}">
                <div class="ord-row">
                    <!-- Order -->
                    <div class="ord-id">
                        <div class="font-extrabold text-white">#{{ $order->id }}</div>
                        <div class="text-xs text-slate-400 leading-tight" title="{{ $order->created_at->format('d M Y, h:i A') }}">{{ $order->created_at->format('d M, h:i A') }}</div>
                    </div>

                    <!-- Customer -->
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 min-w-0"><span class="text-base font-bold text-slate-100 truncate">{{ $order->customer_name }}</span><button type="button" data-phone="{{ $order->customer_name }}" onclick="copyPhone(this)" title="Copy" class="ord-copy"><svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg></button></div>
                        <div class="flex items-center gap-1.5">
                            <span class="font-mono text-sm text-slate-300">{{ $order->customer_phone }}</span>
                            <button type="button" data-phone="{{ $order->customer_phone }}" onclick="copyPhone(this)" title="Copy number"
                                    class="px-1.5 py-0.5 rounded-md text-xs font-bold border border-slate-600 text-slate-300 hover:bg-slate-700 hover:text-white transition">Copy</button>
                        </div>
                    </div>

                    <!-- Address -->
                    <div class="min-w-0 ord-addr">
                        <div class="flex items-center gap-1.5 min-w-0"><span class="text-sm text-slate-300 truncate" title="{{ $order->customer_address }}">📍 {{ $order->customer_address }}</span><button type="button" data-phone="{{ $order->customer_address }}" onclick="copyPhone(this)" title="Copy" class="ord-copy"><svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg></button></div>
                        <div class="text-xs text-purple-400 font-semibold truncate">{{ $zoneName }}</div>
                    </div>

                    <!-- Items -->
                    <div class="flex items-center">
                        @foreach(array_slice($normalized, 0, 3) as $n)
                            <span class="ord-thumb" title="{{ $n['name'] }} × {{ $n['qty'] }}">
                                @if($n['image'])<img src="{{ Storage::url($n['image']) }}" alt="">@endif
                            </span>
                        @endforeach
                        <span class="ml-2 text-sm text-slate-400 whitespace-nowrap">{{ $itemCount }} pc{{ count($normalized) > 3 ? ' +' . (count($normalized) - 3) : '' }}</span>
                    </div>

                    <!-- Total -->
                    <div>
                        <div class="font-extrabold text-white">৳{{ number_format($order->total_amount, 0) }}</div>
                        @if($order->is_sent_to_steadfast)
                            <div class="text-xs font-bold text-emerald-400">Steadfast ✓</div>
                        @else
                            <div class="text-xs text-slate-500">{{ $order->payment_method === 'Cash on Delivery' ? 'COD' : $order->payment_method }}</div>
                        @endif
                    </div>

                    <!-- Status -->
                    <div>
                        <form action="{{ route('admin.orders.status', $order->id) }}" method="POST" onsubmit="return confirmStatus(this)">
                            @csrf
                            <select name="status" data-keep data-current="{{ $order->status }}"
                                    onchange="if (confirmStatus(this.form)) this.form.submit(); else this.value = this.dataset.current;"
                                    class="w-full rounded-lg px-2 py-1.5 text-sm font-bold border focus:outline-none focus:ring-2 focus:ring-purple-500 {{ $badge[$order->status] ?? 'bg-slate-800 text-slate-300 border-slate-700' }}">
                                @foreach(Order::STATUSES as $val => $label)
                                    <option value="{{ $val }}" class="bg-slate-800 text-white" {{ $order->status === $val ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-end gap-1.5">
                        @unless($order->is_sent_to_steadfast)
                            <form action="{{ route('admin.orders.send-to-steadfast', $order->id) }}" method="POST">
                                @csrf
                                <button type="submit" title="Send to Steadfast"
                                        class="ord-btn bg-emerald-600/20 hover:bg-emerald-600/30 text-emerald-400 border-emerald-500/30">🚀</button>
                            </form>
                        @endunless
                        <button type="button" @click="open = !open" title="View details"
                                class="ord-btn bg-purple-500/10 hover:bg-purple-500/20 text-purple-300 border-purple-500/30">
                            <span x-show="!open">▾</span><span x-show="open" x-cloak>▴</span>
                        </button>
                        <form action="{{ route('admin.orders.destroy', $order->id) }}" method="POST"
                              onsubmit="return confirm('Are you sure you want to delete Order #{{ $order->id }}? This action cannot be undone.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Delete order"
                                    class="ord-btn bg-red-600/15 hover:bg-red-600/25 text-red-400 border-red-500/30">🗑</button>
                        </form>
                    </div>
                </div>

                <!-- Details -->
                <div x-show="open" x-cloak class="px-5 py-4 bg-slate-900/60 border-t border-slate-800/60">
                    <div class="grid md:grid-cols-2 gap-4 text-base mb-3">
                        <div><span class="text-sm font-bold uppercase text-slate-400 block">Address</span><span class="text-slate-200">{{ $order->customer_address }}</span></div>
                        <div>
                            <span class="text-sm font-bold uppercase text-slate-400 block">Payment</span>
                            <span class="text-slate-200">{{ $order->payment_method }}</span>
                            @if($order->bkash_trx_id)<span class="font-mono text-slate-300"> · {{ $order->bkash_trx_id }}</span>@endif
                            @if($order->is_sent_to_steadfast && $order->steadfast_consignment_id)
                                <span class="text-emerald-400"> · Steadfast <span class="font-mono">{{ $order->steadfast_consignment_id }}</span></span>
                            @endif
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-base">
                            <thead>
                                <tr class="text-sm font-bold uppercase text-slate-400 border-b border-slate-800/60">
                                    <th class="py-2 pr-3" style="width:56px"></th>
                                    <th class="py-2 px-3">Product</th>
                                    <th class="py-2 px-3 text-center">Price</th>
                                    <th class="py-2 px-3 text-center">Qty</th>
                                    <th class="py-2 pl-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/40 text-slate-300">
                                @foreach($normalized as $n)
                                    <tr>
                                        <td class="py-2 pr-3">
                                            @if($n['image'])
                                                <img src="{{ Storage::url($n['image']) }}" alt="" style="width:44px;height:44px;border-radius:8px;object-fit:cover;">
                                            @else
                                                <span style="display:block;width:44px;height:44px;border-radius:8px;background:#1e293b;"></span>
                                            @endif
                                        </td>
                                        <td class="py-2 px-3">
                                            <span class="font-semibold text-slate-200">{{ $n['name'] }}</span>
                                            @if($n['opt'])<span class="text-sm text-purple-400 font-semibold block">Option: {{ $n['opt'] }}</span>@endif
                                        </td>
                                        <td class="py-2 px-3 text-center">৳{{ number_format($n['price'], 0) }}</td>
                                        <td class="py-2 px-3 text-center">{{ $n['qty'] }}</td>
                                        <td class="py-2 pl-3 text-right font-bold text-white">৳{{ number_format($n['price'] * $n['qty'], 0) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 ml-auto max-w-xs space-y-1 text-base">
                        <div class="flex justify-between text-slate-400"><span>Subtotal</span><span>৳{{ number_format($subtotal, 0) }}</span></div>
                        <div class="flex justify-between text-slate-400">
                            <span>Delivery ({{ $zoneName }})</span>
                            <span class="{{ $chargeAmount <= 0 ? 'text-emerald-400 font-semibold' : '' }}">{{ $chargeAmount <= 0 ? 'ফ্রি ডেলিভারি 🎉' : '৳' . number_format($chargeAmount, 0) }}</span>
                        </div>
                        <div class="flex justify-between text-lg font-bold text-white border-t border-slate-800/60 pt-1">
                            <span>Grand Total</span><span class="text-purple-400">৳{{ number_format($order->total_amount, 0) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="py-16 text-center">
                <div class="text-5xl mb-3">📭</div>
                <p class="text-xl font-bold text-slate-200">No orders found</p>
                <p class="text-base text-slate-400 mt-1">Try a different date range, status or search word.</p>
            </div>
        @endforelse

        @if($orders->hasPages())
            <div class="px-5 py-3 border-t border-slate-800/60">{{ $orders->links() }}</div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
<style>
    [x-cloak] { display: none !important; }

    /* Compact order list (plain CSS so no Tailwind rebuild is needed) */
    .ord-head, .ord-row {
        display: grid;
        grid-template-columns: 100px 215px minmax(0, 1fr) 150px 115px 155px 124px;
        gap: 12px;
        align-items: center;
        padding: 10px 16px;
    }
    .ord-head {
        background: rgba(30, 41, 59, 0.4);
        border-bottom: 1px solid rgba(30, 41, 59, 0.8);
        font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #94a3b8;
    }
    .ord-wrap { border-bottom: 1px solid rgba(30, 41, 59, 0.6); border-left: 4px solid var(--stripe); }
    .ord-wrap:hover > .ord-row { background: rgba(30, 41, 59, 0.35); }
    .ord-thumb {
        display: inline-block; width: 42px; height: 42px; border-radius: 8px; overflow: hidden;
        background: #1e293b; border: 2px solid #0f172a; margin-left: -8px;
    }
    .ord-thumb:first-child { margin-left: 0; }
    .ord-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .ord-btn {
        width: 38px; height: 38px; display: inline-flex; align-items: center; justify-content: center;
        border: 1px solid; border-radius: 8px; font-size: 17px; font-weight: 700; transition: background .15s;
    }
    .ord-copy {
        flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center;
        width: 26px; height: 26px; border: 1px solid #475569; border-radius: 6px; color: #cbd5e1; transition: all .15s;
    }
    .ord-copy:hover { background: #334155; color: #fff; }
    .ord-status-select option { background: #1e293b; }

    /* Smaller screens: two compact lines per order */
    @media (max-width: 1279px) {
        .ord-head { display: none; }
        .ord-row { grid-template-columns: 85px minmax(0, 1fr) auto; row-gap: 6px; }
        .ord-addr { grid-column: 2 / 4; order: 5; }
    }
    @media (max-width: 640px) {
        .ord-row { grid-template-columns: 1fr 1fr; }
        .ord-addr { grid-column: 1 / 3; }
    }
</style>
<script>
    function copyPhone(btn) {
        var text = btn.dataset.phone;
        var done = function () {
            var old = btn.innerHTML;
            btn.innerHTML = btn.classList.contains('ord-copy') ? '✓' : 'Copied ✓';
            btn.style.color = '#34d399';
            setTimeout(function () { btn.innerHTML = old; btn.style.color = ''; }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else {
            var a = document.createElement('textarea');
            a.value = text; document.body.appendChild(a); a.select();
            document.execCommand('copy'); a.remove(); done();
        }
    }

    function confirmStatus(form) {
        var sel = form.querySelector('select[name="status"]');
        if (sel.value === sel.dataset.current) return false;
        if (sel.value === 'cancelled') {
            return confirm('Cancel this order? The items will be put back in stock.');
        }
        if (sel.dataset.current === 'cancelled') {
            return confirm('Re-open this cancelled order? The items will be taken out of stock again.');
        }
        return true;
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form[action*="send-to-steadfast"]').forEach(function (form) {
            form.addEventListener('submit', function () {
                var btn = this.querySelector('button[type="submit"]');
                if (btn) { btn.disabled = true; btn.style.opacity = '.5'; }
            });
        });

        var csvInput = document.getElementById('csvFileInput');
        if (csvInput) {
            csvInput.addEventListener('change', function () {
                if (this.files && this.files.length > 0) {
                    var hiddenInput = document.getElementById('csvFileInputHidden');
                    var dt = new DataTransfer();
                    dt.items.add(this.files[0]);
                    hiddenInput.files = dt.files;
                    document.getElementById('importForm').submit();
                }
            });
        }
    });
</script>
@endsection
