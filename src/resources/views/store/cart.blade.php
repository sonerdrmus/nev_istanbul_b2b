@extends('store.layout')

@section('title', __('store.cart.title'))

@section('content')
    @php
        $selectedCurrency = $selectedCurrency ?? \App\Models\Currency::getDefault();
    @endphp
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-slate-900 tracking-tight">{{ __('store.cart.title') }}</h1>
        <p class="mt-2 text-slate-600">{{ __('store.cart.subtitle') }}</p>
    </div>

    @if($cartItems->isEmpty())
        <div class="rounded-2xl bg-white border border-slate-200 p-12 text-center shadow-sm">
            <div class="w-16 h-16 mx-auto rounded-full bg-slate-100 flex items-center justify-center text-slate-400 text-3xl mb-4">🛒</div>
            <p class="text-slate-600 font-medium">{{ __('store.cart.empty') }}</p>
            <a href="{{ route('home') }}" class="inline-flex mt-4 px-5 py-2.5 rounded-xl bg-primary-500 hover:bg-primary-600 text-white font-medium text-sm transition-colors">{{ __('store.cart.go_products') }}</a>
        </div>
    @else
            <div class="lg:grid lg:grid-cols-12 lg:gap-8">
                <div class="lg:col-span-8">
                    <div class="rounded-2xl bg-white border border-slate-200 shadow-sm overflow-hidden">
                        <ul class="divide-y divide-slate-200">
                            @foreach($cartItems as $item)
                                @php $p = $item->product; @endphp
                                <li class="flex gap-4 p-5 sm:p-6">
                                    <div class="flex-shrink-0 w-24 h-24 rounded-xl bg-slate-100 overflow-hidden flex items-center justify-center">
                                        @if($p->image)
                                            <img src="{{ \App\Support\MediaUrl::public($p->image) }}" alt="{{ $p->localized_name }}" class="w-full h-full object-cover">
                                        @else
                                            <span class="text-slate-400 text-2xl">📦</span>
                                        @endif
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-xs text-primary-600 font-medium">{{ $p->company?->name }}</p>
                                        <h2 class="font-semibold text-slate-900 truncate">{{ $p->localized_name }}</h2>
                                        @if(($item->separate_order ?? null) === 'same')
                                            <p class="mt-1 inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">{{ __('store.cart.separate_same') }}</p>
                                        @elseif(($item->separate_order ?? null) === 'different')
                                            <p class="mt-1 inline-flex rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-800 ring-1 ring-sky-200">{{ __('store.cart.separate_different') }}</p>
                                        @endif
                                        @if(!empty($item->variation_data) && is_array($item->variation_data))
                                            <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">{{ __('store.cart.selected_variations') }}</p>
                                                <div class="mt-2.5 space-y-2">
                                                @foreach($item->variation_data as $optName => $optValue)
                                                    @if($optName === 'quick_order')
                                                        @continue
                                                    @endif
                                                    @if($optName === 'product_customization')
                                                        @if($optValue === 'skipped')
                                                            <div class="rounded-lg bg-white px-2.5 py-2 text-sm text-slate-700"><span class="font-medium">{{ __('store.product.customization_summary_section_label') }}:</span> {{ __('store.product.skip_customization') }}</div>
                                                        @endif
                                                        @continue
                                                    @endif
                                                    @if($optName === 'product_customization_notes')
                                                        @if(is_string($optValue) && trim($optValue) !== '')
                                                            <div class="rounded-lg bg-white px-2.5 py-2 text-sm text-slate-700"><span class="font-medium">{{ __('store.product.customization_panel_title') }}:</span> {{ $optValue }}</div>
                                                        @endif
                                                        @continue
                                                    @endif
                                                    @if($optName === 'product_customization_table' && is_array($optValue))
                                                        @php
                                                            $custRows = $optValue['rows'] ?? (isset($optValue['row_id']) ? [$optValue] : []);
                                                        @endphp
                                                        @if(count($custRows) > 0)
                                                            <div class="rounded-lg bg-white px-2.5 py-2 text-sm text-slate-700">
                                                                <span class="font-medium">{{ __('store.product.customization_summary_section_label') }}</span>
                                                                <ul class="mt-0.5 ml-3 list-disc space-y-0.5 text-slate-600">
                                                                    @foreach($custRows as $crow)
                                                                        <li>
                                                                            {{ \App\Support\CatalogLabelTranslator::label((string) ($crow['konum'] ?? '')) }} — {{ $crow['en_boy_cm'] ?? '' }}
                                                                            @if(!empty($crow['alan_cm2_display']))
                                                                                · {{ __('store.product.customization_area_cm2', ['area' => $crow['alan_cm2_display']]) }}
                                                                            @elseif(!empty($crow['alan_m2_display']))
                                                                                · {{ __('store.product.customization_area_sqm', ['area' => $crow['alan_m2_display']]) }}
                                                                            @endif
                                                                            @if(!empty($crow['ebat']))
                                                                                · {{ __('store.product.customization_matched_ebat', ['ebat' => $crow['ebat']]) }}
                                                                            @endif
                                                                            @if(!empty($crow['renk_sayisi']))
                                                                                · {{ $crow['renk_sayisi'] }} {{ __('store.product.customization_colors_unit') }}
                                                                            @endif
                                                                            · {{ \App\Support\CatalogLabelTranslator::label((string) ($crow['baski_teknigi'] ?? '')) }}
                                                                        </li>
                                                                    @endforeach
                                                                </ul>
                                                            </div>
                                                        @endif
                                                    @else
                                                        @php $detailRows = \App\Support\VariationSelectionDisplay::rows($optValue); @endphp
                                                        @if($detailRows !== [])
                                                            <div class="rounded-lg border border-slate-200 bg-white px-3 py-2.5">
                                                                <p class="text-sm font-semibold text-slate-800">{{ \App\Support\CatalogLabelTranslator::label((string) $optName) }}</p>
                                                                <dl class="mt-1.5 divide-y divide-slate-100">
                                                                    @foreach($detailRows as $detailRow)
                                                                        @if(!empty($detailRow['divider']))
                                                                            <div class="border-t border-slate-200"></div>
                                                                        @else
                                                                            <div class="grid grid-cols-[minmax(7rem,auto)_1fr] gap-x-3 gap-y-0.5 py-1 first:pt-0 last:pb-0 text-sm">
                                                                                @if(($detailRow['label'] ?? '') !== '')
                                                                                    <dt class="font-medium text-slate-500">{{ $detailRow['label'] }}</dt>
                                                                                    <dd class="min-w-0 whitespace-pre-wrap break-words text-slate-800">{{ $detailRow['value'] }}</dd>
                                                                                @else
                                                                                    <dd class="col-span-2 min-w-0 whitespace-pre-wrap break-words text-slate-800">{{ $detailRow['value'] }}</dd>
                                                                                @endif
                                                                            </div>
                                                                        @endif
                                                                    @endforeach
                                                                </dl>
                                                            </div>
                                                        @endif
                                                    @endif
                                                @endforeach
                                                </div>
                                            </div>
                                        @endif
                                        @if(!empty($item->size_quantities) && is_array($item->size_quantities))
                                            @php $sizeParts = array_filter($item->size_quantities, fn($q) => (int)$q > 0); @endphp
                                            @if(count($sizeParts) > 0)
                                                <p class="mt-2 text-sm text-slate-600">{{ __('store.cart.size_breakdown') }} @foreach($sizeParts as $size => $qty){{ $size }}: {{ $qty }}@if(!$loop->last), @endif @endforeach</p>
                                            @endif
                                        @endif
                                        @if(!empty($item->quick_order['notes'] ?? null))
                                            <p class="mt-2 text-sm text-slate-600">{{ __('store.product.quick_order_summary') }}:</p>
                                            <p class="mt-1 text-sm text-slate-700 whitespace-pre-wrap">{{ $item->quick_order['notes'] }}</p>
                                        @endif
                                        @php $quickImgs = \App\Support\QuickOrderImages::list($item->quick_order ?? null); @endphp
                                        @if(count($quickImgs) > 0)
                                            <div class="mt-2 flex flex-wrap gap-2">
                                                @foreach($quickImgs as $qi)
                                                    <a href="{{ $qi['url'] }}" target="_blank" rel="noopener" class="block h-16 w-16 overflow-hidden rounded-lg border border-slate-200 bg-white hover:border-primary-400" title="{{ __('store.product.quick_order_image_label') }} {{ $loop->iteration }}">
                                                        <img src="{{ $qi['url'] }}" alt="{{ __('store.product.quick_order_image_label') }} {{ $loop->iteration }}" class="h-full w-full object-cover" loading="lazy">
                                                    </a>
                                                @endforeach
                                            </div>
                                        @endif
                                        @php
    $isQuickOrderLine = ! empty($item->is_quick_order) || (is_array($item->quick_order ?? null) && $item->quick_order !== []);
    $unitTry = (float) ($item->unit_price_try ?? $item->subtotal / max(1, (int) $item->quantity));
    $unitConverted = $selectedCurrency->convertFromTRY($unitTry);
@endphp
                                        @unless($isQuickOrderLine)
                                        <p class="hidden text-slate-500 text-sm mt-0.5 whitespace-nowrap">
                                            {{ $selectedCurrency->format($unitConverted) }} × {{ $item->quantity }} {{ __('store.cart.units') }}
                                        </p>
                                        @endunless
                                    </div>
                                    <div class="flex flex-col items-end gap-2">
                                        @if($isQuickOrderLine)
                                            <p class="text-right text-sm font-semibold text-slate-500">{{ __('store.cart.price_on_quote') }}</p>
                                        @else
                                            @php
                                                // $item->subtotal zaten TL cinsinden (getCartItems'da çevrildi)
                                                $convertedSubtotal = $selectedCurrency->convertFromTRY($item->subtotal);
                                            @endphp
                                            <p class="font-bold text-slate-900 whitespace-nowrap">{{ $selectedCurrency->format($convertedSubtotal) }}</p>
                                        @endif
                                        <form action="{{ route('store.cart.remove', $item->cart_key) }}" method="POST" onsubmit="return confirm(@js(__('store.cart.remove_confirm')));">
                                            @csrf
                                            <button type="submit" class="text-sm text-red-600 hover:text-red-700 font-medium">{{ __('store.cart.remove') }}</button>
                                        </form>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ route('home') }}" class="px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 font-medium text-sm hover:bg-slate-50 transition-colors">{{ __('store.cart.continue_shopping') }}</a>
                    </div>
                </div>

                <div class="mt-8 lg:mt-0 lg:col-span-4">
                    <div class="rounded-2xl bg-white border border-slate-200 shadow-sm p-6 sticky top-24">
                        <h2 class="text-lg font-semibold text-slate-900 mb-4">{{ __('store.cart.order_summary') }}</h2>
                        @php
                            $cartHasPricedItems = $cartItems->contains(fn ($row) => empty($row->is_quick_order) && (! is_array($row->quick_order ?? null) || $row->quick_order === []));
                            $convertedCartTotal = $selectedCurrency->convertFromTRY($cartTotal);
                        @endphp
                        <div class="space-y-2 text-sm">
                            <div class="flex justify-between text-slate-600">
                                <span>{{ __('store.cart.items_count', ['count' => $cartCount]) }}</span>
                                <span class="whitespace-nowrap">{{ $cartHasPricedItems ? $selectedCurrency->format($convertedCartTotal) : __('store.cart.price_on_quote') }}</span>
                            </div>
                            <div class="border-t border-slate-200 pt-3 mt-3 flex justify-between font-semibold text-slate-900 text-base">
                                <span>{{ __('store.cart.total') }}</span>
                                <span class="whitespace-nowrap">{{ $cartHasPricedItems ? $selectedCurrency->format($convertedCartTotal) : __('store.cart.price_on_quote') }}</span>
                            </div>
                        </div>
                        <p class="text-xs text-slate-500 mt-3">{{ __('store.cart.payment_line') }}</p>
                        <a href="{{ route('store.checkout') }}" class="mt-5 w-full inline-flex items-center justify-center gap-2 px-5 py-3.5 rounded-xl bg-primary-500 hover:bg-primary-600 text-white font-semibold shadow-sm hover:shadow transition-all duration-200">
                            {{ __('store.cart.checkout') }}
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg>
                        </a>
                    </div>
                        <form action="{{ route('store.cart.clear') }}" method="POST" class="mt-3" onsubmit="return confirm(@js(__('store.cart.clear_confirm')));">
                            @csrf
                            <button type="submit" class="w-full rounded-xl border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-600 transition-colors hover:bg-red-50">{{ __('store.cart.clear') }}</button>
                        </form>
                </div>
            </div>
    @endif
@endsection
