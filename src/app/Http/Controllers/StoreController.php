<?php

namespace App\Http\Controllers;

use App\Mail\OrderPendingAdminMail;
use App\Mail\OrderPendingCustomerMail;
use App\Models\BankAccount;
use App\Models\BannerSlide;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariationOption;
use App\Models\ShippingMethod;
use App\Models\SizeTable;
use App\Support\FirewallSafeBody;
use App\Support\OrderPendingMailData;
use App\Support\ProductVariationFlowSteps;
use App\Support\MediaUrl;
use App\Support\DeliveryMethodCatalog;
use App\Support\DimensionMultiplierCatalog;
use App\Support\PackagingPreferenceCatalog;
use App\Support\ProductCustomizationCatalog;
use App\Support\ProductCustomizationPrintTotal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class StoreController extends Controller
{
    private function cartKey(int $productId): string
    {
        return $productId.'-'.bin2hex(random_bytes(4));
    }

    /** Aynı ürünün her sepete eklenişi ayrı satırdır; seçimlerin aynı olup olmadığını ayırır. */
    private function variationSelectionSignature(mixed $variationData): string
    {
        if (! is_array($variationData) || $variationData === []) {
            return '';
        }

        $copy = $variationData;
        unset($copy['quick_order']);
        $this->ksortRecursive($copy);

        return json_encode($copy) ?: '';
    }

    private function ksortRecursive(array &$value): void
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                $this->ksortRecursive($item);
            }
        }
        unset($item);
        ksort($value);
    }

    private function markSeparateCartLines(\Illuminate\Support\Collection $items): void
    {
        $groups = [];
        foreach ($items as $item) {
            $groups[(int) $item->product->id][] = $item;
        }

        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }

            $counts = [];
            foreach ($group as $item) {
                $signature = $this->variationSelectionSignature($item->variation_data ?? null);
                $counts[$signature] = ($counts[$signature] ?? 0) + 1;
            }

            foreach ($group as $item) {
                $signature = $this->variationSelectionSignature($item->variation_data ?? null);
                $item->separate_order = ($counts[$signature] ?? 0) > 1 ? 'same' : 'different';
            }
        }
    }

    private function variationValueIsBlank(mixed $value): bool
    {
        if (is_array($value)) {
            if (array_key_exists('option', $value)) {
                return $this->variationValueIsBlank($value['option']);
            }
            if ($value === []) {
                return true;
            }
            foreach ($value as $item) {
                if (! $this->variationValueIsBlank($item)) {
                    return false;
                }
            }

            return true;
        }

        if ($value === null || is_bool($value)) {
            return true;
        }

        return trim((string) $value) === '';
    }

    /**
     * Ürün sayfası seçim anahtarını trimler. Veritabanındaki varyasyon adının
     * sonundaki boşluk ile formun gönderdiği anahtar bu yüzden ayrışmasın.
     */
    private function normalizeVariationLabel(string $name): string
    {
        $normalized = preg_replace('/^\s+|\s+$/u', '', $name);

        return is_string($normalized) ? $normalized : trim($name);
    }

    /**
     * @param  array<mixed, mixed>  $variationData
     * @return array<string, mixed>
     */
    private function variationDataWithNormalizedKeys(array $variationData): array
    {
        $normalized = [];
        foreach ($variationData as $key => $value) {
            if (! is_string($key) && ! is_int($key)) {
                continue;
            }
            $label = $this->normalizeVariationLabel((string) $key);
            if ($label === '') {
                continue;
            }
            if (! array_key_exists($label, $normalized) || $this->variationValueIsBlank($normalized[$label])) {
                $normalized[$label] = $value;
            }
        }

        return $normalized;
    }

    /** @param  array<string, mixed>|null  $sizeQuantities */
    private function sizeQuantitiesHaveUnits(?array $sizeQuantities): bool
    {
        if ($sizeQuantities === null || $sizeQuantities === []) {
            return false;
        }

        foreach ($sizeQuantities as $qty) {
            if ((int) $qty > 0) {
                return true;
            }
        }

        return false;
    }

    private function sizeTableFallbackLabel(mixed $variation): string
    {
        $option = $variation->options->first();
        $label = $this->normalizeVariationLabel((string) ($option->option_value ?? ''));
        if ($label !== '') {
            return $label;
        }

        return $this->normalizeVariationLabel((string) $variation->name);
    }

    private function getCart(): array
    {
        return session('cart', []);
    }

    /**
     * Aynı beden etiketi birden fazla tabloda varsa, tablo sort_order + kolon sırasına göre ilk eşleşen çarpan kullanılır.
     *
     * @return array<string, float> size_value => multiplier
     */
    private function buildSizeValueMultiplierMap(): array
    {
        if (! \App\Support\SchemaInfo::hasColumn('size_table_columns', 'price_multiplier')) {
            return [];
        }
        $map = [];
        $tables = SizeTable::with(['columns' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        foreach ($tables as $table) {
            foreach ($table->columns as $col) {
                if (! array_key_exists($col->size_value, $map)) {
                    $m = (float) ($col->price_multiplier ?? 1);
                    $map[$col->size_value] = max(0.0, $m);
                }
            }
        }

        return $map;
    }

    /** Beden adetleriyle fiyat ağırlığı: Σ(adet × çarpan). */
    private function sizePricingWeightFromQuantities(array $sizeQuantities, array $multiplierMap): float
    {
        $w = 0.0;
        foreach ($sizeQuantities as $label => $qty) {
            $q = (int) $qty;
            if ($q <= 0) {
                continue;
            }
            $m = $multiplierMap[(string) $label] ?? 1.0;
            $w += $q * $m;
        }

        return $w;
    }

    /** @return \Illuminate\Support\Collection<int, object{product: Product, quantity: int, subtotal: float, cart_key: string, unit_price_try: float}> */
    private function getCartItems(): \Illuminate\Support\Collection
    {
        $cart = $this->getCart();
        if (empty($cart)) {
            return collect();
        }
        $productIds = array_unique(array_column($cart, 'product_id'));
        $products = Product::with(['company', 'currency', 'priceTiers'])->whereIn('id', $productIds)->get()->keyBy('id');
        $items = collect();
        $sizeMultiplierMap = $this->buildSizeValueMultiplierMap();
        foreach ($cart as $key => $item) {
            $product = $products->get($item['product_id'] ?? 0);
            if (! $product || ($item['quantity'] ?? 0) < 1) {
                continue;
            }
            $qty = (int) $item['quantity'];
            $customerGroupId = auth()->check() && auth()->user()->company?->customer_group_id
                ? (int) auth()->user()->company->customer_group_id
                : 1;

            $discountPercent = $this->getCustomerDiscountPercent();
            $discountUnitTry = $product->getDiscountUnitPriceInTRY(1, $customerGroupId);
            $normalUnitTry = $product->getPriceInTRY($discountPercent);
            $baseUnitTry = $discountUnitTry !== null && $discountUnitTry < $normalUnitTry
                ? $discountUnitTry * (1 - (($discountPercent ?? 0) / 100))
                : $normalUnitTry;
            $unitTry = $baseUnitTry * $product->resolveQuantityPriceMultiplier($qty);

            $variationData = $item['variation_data'] ?? null;
            if (is_array($variationData) && $variationData !== []) {
                $product->loadMissing('variations.options');
                $unitTry *= ProductVariationOption::combinedMultiplierForSelections($product, $variationData);
                $unitTry += ProductVariationOption::additiveExtraTryForSelections($variationData);
                // Etiket türü / ambalaj kütüphane fiyatı (adet başına, sunucuda DB'den hesaplanır)
                $unitTry += ProductVariationOption::presetAdditiveTryForSelections($product, $variationData);
            }

            $sizeQuantities = $item['size_quantities'] ?? null;
            $pricingWeight = $qty;
            if (is_array($sizeQuantities) && $sizeQuantities !== [] && $sizeMultiplierMap !== []) {
                $pricingWeight = $this->sizePricingWeightFromQuantities($sizeQuantities, $sizeMultiplierMap);
            } elseif (is_array($sizeQuantities) && $sizeQuantities !== [] && $sizeMultiplierMap === []) {
                $pricingWeight = (float) array_sum(array_map('intval', $sizeQuantities));
            }

            $printUnitTry = is_array($variationData)
                ? ProductCustomizationPrintTotal::tryFromVariationData($variationData)
                : 0.0;
            $printLineTry = is_array($variationData)
                ? ProductCustomizationPrintTotal::lineTotalTryFromVariationData($variationData, $qty)
                : 0.0;

            $quickOrder = $item['quick_order'] ?? null;
            $isQuickOrder = is_array($quickOrder) && $quickOrder !== [];
            // Hızlı sipariş / özel tasarım talebi: fiyat gösterilmez, toplam 0.
            if ($isQuickOrder) {
                $unitTry = 0.0;
                $printUnitTry = 0.0;
                $printLineTry = 0.0;
            }

            $items->push((object) [
                'product' => $product,
                'quantity' => $qty,
                'subtotal' => ($unitTry * $pricingWeight) + $printLineTry,
                'cart_key' => $key,
                'unit_price_try' => $unitTry,
                'print_total_try' => $printUnitTry,
                'print_line_total_try' => $printLineTry,
                'variation_data' => $item['variation_data'] ?? null,
                'size_quantities' => $item['size_quantities'] ?? null,
                'quick_order' => $quickOrder,
                'is_quick_order' => $isQuickOrder,
                'separate_order' => null,
            ]);
        }

        $this->markSeparateCartLines($items);

        return $items;
    }

    public function index(): View
    {
        $baseQuery = Product::with(['company', 'category.parent', 'currency', 'productImages'])
            ->active()
            ->visibleInStore();

        $parentSlug = request('parent');
        $categorySlug = request('category');
        $currentCategory = null;
        if ($categorySlug) {
            $currentCategory = Category::with([
                'parent',
                'children' => fn ($q) => $q->active()->orderBy('sort_order')->orderBy('name'),
            ])->where('slug', $categorySlug)->first();
            if ($currentCategory) {
                if ($currentCategory->children->isNotEmpty()) {
                    $childIds = $currentCategory->children->pluck('id')->all();
                    $baseQuery->whereIn('category_id', $childIds);
                } else {
                    $baseQuery->where('category_id', $currentCategory->id);
                }
            }
        } elseif ($parentSlug) {
            $currentCategory = Category::with([
                'children' => fn ($q) => $q->active()->orderBy('sort_order')->orderBy('name'),
            ])->where('slug', $parentSlug)->first();
            if ($currentCategory && $currentCategory->children->isNotEmpty()) {
                $childIds = $currentCategory->children->pluck('id')->all();
                $baseQuery->whereIn('category_id', $childIds);
            }
        }

        $searchQuery = request('q');
        if ($searchQuery !== null && $searchQuery !== '') {
            $baseQuery->where(function ($q) use ($searchQuery) {
                $q->where('name', 'like', '%' . $searchQuery . '%')
                    ->orWhere('name_en', 'like', '%' . $searchQuery . '%')
                    ->orWhere('description', 'like', '%' . $searchQuery . '%')
                    ->orWhere('description_en', 'like', '%' . $searchQuery . '%');
            });
        }

        // Filtreler: marka, stok, durum
        $companyId = request('company');
        if ($companyId !== null && $companyId !== '') {
            $baseQuery->where('company_id', (int) $companyId);
        }
        $statusSatista = request('status_satista');
        $statusYakinda = request('status_yakinda');
        if ($statusSatista === '1' && $statusYakinda !== '1') {
            $baseQuery->where('status', 'satista');
        } elseif ($statusYakinda === '1' && $statusSatista !== '1') {
            $baseQuery->where('status', 'yakinda_gelecek');
        } elseif ($statusSatista === '1' && $statusYakinda === '1') {
            // İkisi de seçili: zaten visibleInStore = satista + yakinda
        }

        // Sıralama
        $sort = request('sort', 'default');
        match ($sort) {
            'name_asc' => $baseQuery->orderBy('name'),
            'name_desc' => $baseQuery->orderByDesc('name'),
            'price_asc' => $baseQuery->orderBy('price'),
            'price_desc' => $baseQuery->orderByDesc('price'),
            'newest' => $baseQuery->orderByDesc('created_at'),
            default => $baseQuery->orderBy('sort_order')->orderBy('name'),
        };

        // Sayfalama yok: liste aşağı kaydırılarak devam eder.
        $products = $baseQuery->limit(500)->get();

        $cartCount = collect($this->getCart())->sum('quantity');
        $canSeePrices = auth()->check();
        $customerDiscountPercent = $this->getCustomerDiscountPercent();

        $currencies = $this->getCurrenciesForCurrentUser();
        $selectedCurrencyCode = request('currency', session('store_currency', 'TRY'));
        $selectedCurrency = $currencies->firstWhere('code', $selectedCurrencyCode) ?? $currencies->first() ?? Currency::getDefault();
        if ($selectedCurrency) {
            session(['store_currency' => $selectedCurrency->code]);
        }

        $bannerSlides = collect();
        $homeCategoryShowcase = collect();
        $homeProductShowcase = collect();
        $blogPosts = collect();
        if (\App\Support\SchemaInfo::hasTable('blog_posts')) {
            $blogPosts = BlogPost::query()
                ->published()
                ->orderBy('sort_order')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->get();
        }
        if (! $currentCategory) {
            $bannerSlides = BannerSlide::forHome()->get();
            // Anasayfa: tüm aktif üst kategoriler (görsel yoksa kart yine görünür)
            $homeCategoryShowcase = Category::query()
                ->active()
                ->roots()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();
            if (\App\Support\SchemaInfo::hasColumn('products', 'show_on_home')) {
                $homeProductShowcase = Product::query()
                    ->active()
                    ->visibleInStore()
                    ->where('show_on_home', true)
                    ->with(['productImages' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
                    ->orderBy('home_showcase_order')
                    ->orderBy('name')
                    ->get();
            }
        } elseif (
            $currentCategory->relationLoaded('children')
            && $currentCategory->children->isNotEmpty()
        ) {
            // Üst kategori seçilince: tüm aktif alt kategoriler (görsel zorunlu değil)
            $homeCategoryShowcase = $currentCategory->children
                ->filter(fn (Category $child) => (bool) $child->is_active)
                ->sortBy([
                    ['sort_order', 'asc'],
                    ['name', 'asc'],
                ])
                ->values();
        }

        return view('store.index', compact('products', 'cartCount', 'canSeePrices', 'currentCategory', 'selectedCurrency', 'currencies', 'searchQuery', 'customerDiscountPercent', 'bannerSlides', 'homeCategoryShowcase', 'homeProductShowcase', 'blogPosts'));
    }

    /** Giriş yapmış müşterinin şirketindeki kâr marjı (indirim) yüzdesi; yoksa null */
    private function getCustomerDiscountPercent(): ?float
    {
        if (! auth()->check()) {
            return null;
        }
        $company = auth()->user()->company;
        if (! $company) {
            return null;
        }
        $pct = (float) $company->profit_margin_percentage;

        return $pct > 0 ? $pct : null;
    }

    /** Giriş yapmış bayi için izin verilen para birimleri; misafir veya admin için tüm aktif para birimleri. */
    private function getCurrenciesForCurrentUser(): Collection
    {
        return Currency::forCurrentUserWithTcmbSpot();
    }

    /** Ürün detay sayfası — misafirler de görebilir */
    public function showProduct(\Illuminate\Http\Request $request, string $locale, Product $product): View|\Illuminate\Http\RedirectResponse
    {
        if (! $product->is_active) {
            abort(404);
        }

        $rawSegment = (string) $request->segment(3);
        if ($rawSegment !== '' && $rawSegment !== (string) $product->slug && ctype_digit($rawSegment)) {
            return redirect()->route('store.product.show', ['locale' => $locale, 'product' => $product], 301);
        }
        $product->load([
            'company',
            'category.parent',
            'currency',
            'priceTiers',
            'productImages',
            'customizationRows' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('id'),
            'variations.options' => fn ($q) => $q->with([
                'interfaceColorVariation.fabricTypeVariation',
                'interfaceColorVariation.fabricTypeVariations',
                'interfaceFabricTypeVariation',
                'interfaceLabelTypeVariation',
                'interfacePackagingPreferenceVariation',
                'interfaceCertificateVariation',
                'interfaceDeliveryMethodVariation',
                'interfaceMoldModelVariation',
                'interfaceProductModelVariation',
                'sizeTable.columns',
            ]),
        ]);
        $this->filterFabricVariationOptionsForProduct($product);
        $this->filterMoldModelVariationOptionsForProduct($product);
        $this->filterProductModelVariationOptionsForProduct($product);
        $this->filterSizeTableVariationOptionsForProduct($product);
        $this->filterPackagingVariationOptionsForProduct($product);
        $product->setRelation(
            'variations',
            ProductVariationFlowSteps::topologicallySorted(
                $product->variations->filter(fn ($variation) => $variation->options->isNotEmpty())->values()
            )
        );
        $canSeePrices = auth()->check();
        $customerDiscountPercent = $this->getCustomerDiscountPercent();
        $customerGroupId = auth()->check() && auth()->user()->company?->customer_group_id
            ? (int) auth()->user()->company->customer_group_id
            : 1;
        $currencies = $this->getCurrenciesForCurrentUser();
        $selectedCurrencyCode = request('currency', session('store_currency', 'TRY'));
        $selectedCurrency = $currencies->firstWhere('code', $selectedCurrencyCode) ?? $currencies->first() ?? Currency::getDefault();
        if ($selectedCurrency) {
            session(['store_currency' => $selectedCurrency->code]);
        }

        $sizeTables = SizeTable::query()
            ->with('columns')
            ->visibleForProduct((int) $product->getKey())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $productCustomization = ($product->customization_enabled ?? true)
            ? ProductCustomizationCatalog::forStore($product)
            : ['rows' => collect(), 'print_techniques' => [], 'default_print_slug' => 'emprime', 'max_color_count' => 7];
        $dimensionMultipliersByPrint = DimensionMultiplierCatalog::groupedForStore($product);
        $packagingCatalog = PackagingPreferenceCatalog::forStore();
        $deliveryCatalog = DeliveryMethodCatalog::forStore();

        return view('store.product', compact('product', 'canSeePrices', 'selectedCurrency', 'currencies', 'customerDiscountPercent', 'customerGroupId', 'sizeTables', 'productCustomization', 'dimensionMultipliersByPrint', 'packagingCatalog', 'deliveryCatalog'));
    }

    /**
     * "Kumaş türü" varyasyonu seçeneklerini yalnızca Varyasyon yönetiminde bu ürüne
     * atanmış kumaşları gösterecek şekilde filtreler.
     */
    private function filterFabricVariationOptionsForProduct(Product $product): void
    {
        $hiddenFabricIds = $product->hiddenFabricTypeVariationIds();
        if ($hiddenFabricIds === []) {
            return;
        }

        foreach ($product->variations as $variation) {
            if ((string) $variation->type !== 'fabric') {
                continue;
            }

            $filtered = $variation->options->reject(
                fn ($option): bool => $option->interface_fabric_type_variation_id !== null
                    && in_array((int) $option->interface_fabric_type_variation_id, $hiddenFabricIds, true)
            )->values();

            $variation->setRelation('options', $filtered);
        }
    }

    /**
     * "Kalıp Modeli" varyasyonu seçeneklerini yalnızca Varyasyon yönetiminde bu ürüne
     * atanmış kalıpları gösterecek şekilde filtreler.
     */
    private function filterMoldModelVariationOptionsForProduct(Product $product): void
    {
        $hiddenMoldIds = $product->hiddenMoldModelVariationIds();
        if ($hiddenMoldIds === []) {
            return;
        }

        foreach ($product->variations as $variation) {
            if ((string) $variation->type !== 'mold_model_type') {
                continue;
            }

            $filtered = $variation->options->reject(
                fn ($option): bool => $option->interface_mold_model_variation_id !== null
                    && in_array((int) $option->interface_mold_model_variation_id, $hiddenMoldIds, true)
            )->values();

            $variation->setRelation('options', $filtered);
        }
    }

    /**
     * "Model" varyasyonu seçeneklerini yalnızca Varyasyon yönetiminde bu ürüne
     * atanmış modelleri gösterecek şekilde filtreler.
     */
    private function filterProductModelVariationOptionsForProduct(Product $product): void
    {
        $hiddenModelIds = $product->hiddenProductModelVariationIds();
        if ($hiddenModelIds === []) {
            return;
        }

        foreach ($product->variations as $variation) {
            if ((string) $variation->type !== 'model_type') {
                continue;
            }

            $filtered = $variation->options->reject(
                fn ($option): bool => $option->interface_product_model_variation_id !== null
                    && in_array((int) $option->interface_product_model_variation_id, $hiddenModelIds, true)
            )->values();

            $variation->setRelation('options', $filtered);
        }
    }

    /**
     * "Ambalaj Türü" seçeneklerini yalnızca bu ürüne atanmış ambalajlarla sınırlar.
     */
    private function filterPackagingVariationOptionsForProduct(Product $product): void
    {
        $hiddenPackagingIds = $product->hiddenPackagingPreferenceVariationIds();
        if ($hiddenPackagingIds === []) {
            return;
        }

        foreach ($product->variations as $variation) {
            if ((string) $variation->type !== 'packaging_type') {
                continue;
            }

            $filtered = $variation->options->reject(
                fn ($option): bool => $option->interface_packaging_preference_variation_id !== null
                    && in_array((int) $option->interface_packaging_preference_variation_id, $hiddenPackagingIds, true)
            )->values();

            $variation->setRelation('options', $filtered);
        }
    }

    /**
     * "Beden Tablosu" seçeneklerini: global tablolar + bu ürüne atanmış tablolar
     * kalacak; başka ürüne özel atananlar gizlenecek şekilde filtreler.
     */
    private function filterSizeTableVariationOptionsForProduct(Product $product): void
    {
        $hiddenSizeTableIds = $product->hiddenSizeTableIds();
        if ($hiddenSizeTableIds === []) {
            return;
        }

        foreach ($product->variations as $variation) {
            if ((string) $variation->type !== 'size_table') {
                continue;
            }

            $filtered = $variation->options->reject(
                fn ($option): bool => $option->size_table_id !== null
                    && in_array((int) $option->size_table_id, $hiddenSizeTableIds, true)
            )->values();

            $variation->setRelation('options', $filtered);
        }
    }

    /** Header arama için: 3+ karakterde ürün listesi (görsel + isim) JSON döner. */
    public function searchProducts(Request $request): \Illuminate\Http\JsonResponse
    {
        $q = trim((string) $request->get('q', ''));
        if (strlen($q) < 3) {
            return response()->json(['products' => []]);
        }
        $products = Product::with('category')
            ->active()
            ->visibleInStore()
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', '%' . $q . '%')
                    ->orWhere('name_en', 'like', '%' . $q . '%')
                    ->orWhere('description', 'like', '%' . $q . '%')
                    ->orWhere('description_en', 'like', '%' . $q . '%');
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'name_en', 'name_it', 'slug', 'image']);
        $items = $products->map(function ($p) {
            return [
                'id' => $p->id,
                'name' => $p->localized_name,
                'url' => route('store.product.show', $p),
                'image' => $p->image ? MediaUrl::public($p->image) : null,
            ];
        });
        return response()->json(['products' => $items->all()]);
    }

    public function cart(): View
    {
        $cartItems = $this->getCartItems();
        $cartTotal = $cartItems->sum('subtotal');
        $cartCount = $cartItems->sum('quantity');

        $currencies = $this->getCurrenciesForCurrentUser();
        $selectedCurrencyCode = request('currency', session('store_currency', 'TRY'));
        $selectedCurrency = $currencies->firstWhere('code', $selectedCurrencyCode) ?? $currencies->first() ?? Currency::getDefault();
        if ($selectedCurrency) {
            session(['store_currency' => $selectedCurrency->code]);
        }

        return view('store.cart', compact('cartItems', 'cartTotal', 'cartCount', 'selectedCurrency', 'currencies'));
    }

    public function addToCart(Request $request)
    {
        $this->decodeFirewallSafeFields($request, ['variation_data', 'size_quantities', 'quick_order_notes', 'quick_order_text']);

        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'nullable|integer|min:1',
            'variation_data' => 'nullable|string',
            'size_quantities' => 'nullable|string',
            'quick_order_notes' => 'nullable|string',
            'quick_order_image' => 'nullable|image|max:4096',
            'quick_order_images' => 'nullable|array|max:8',
            'quick_order_images.*' => 'image|max:4096',
        ]);
        $product = Product::findOrFail($request->product_id);
        if (! $product->isOnSale()) {
            return redirect()->back()->with('error', __('store.flash.product_not_for_sale'));
        }
        $minOrder = $product->getMinimumOrderQuantity();
        $sizeQuantities = null;
        if (! empty($request->size_quantities)) {
            $decoded = json_decode($request->size_quantities, true);
            if (is_array($decoded)) {
                $sizeQuantities = array_map('intval', $decoded);
                $qtyFromSizes = array_sum($sizeQuantities);
                $qty = $qtyFromSizes;
                if ($qty < $minOrder) {
                    return redirect()->back()->with('error', __('store.flash.min_qty_sizes', ['min' => $minOrder, 'qty' => $qty]));
                }
            }
        }
        if ($sizeQuantities === null) {
            $qty = (int) ($request->quantity ?: $minOrder);
        }
        if ($qty < $minOrder) {
            return redirect()->back()->with('error', __('store.flash.min_qty', ['min' => $minOrder]));
        }
        $variationData = null;
        if (! empty($request->variation_data)) {
            $decoded = json_decode($request->variation_data, true);
            if (is_array($decoded) && ! empty($decoded)) {
                $variationData = $this->variationDataWithNormalizedKeys($decoded);
            }
        }

        $quickOrder = null;
        $quickNotes = trim((string) $request->input('quick_order_notes', ''));
        $quickFiles = [];
        $multiFiles = $request->file('quick_order_images', []);
        if (! is_array($multiFiles)) {
            $multiFiles = $multiFiles ? [$multiFiles] : [];
        }
        foreach ($multiFiles as $file) {
            if ($file instanceof \Illuminate\Http\UploadedFile && $file->isValid()) {
                $quickFiles[] = $file;
            }
        }
        $legacyFile = $request->file('quick_order_image');
        if ($legacyFile instanceof \Illuminate\Http\UploadedFile && $legacyFile->isValid()) {
            $quickFiles[] = $legacyFile;
        }
        $quickFiles = array_slice($quickFiles, 0, 8);
        $isQuickOrder = $request->input('order_mode') === 'quick' || $quickNotes !== '' || $quickFiles !== [];
        if ($isQuickOrder) {
            if ($quickNotes === '' && $quickFiles === []) {
                return redirect()->back()->withInput()->with('error', __('store.flash.quick_order_required'));
            }
            if ($quickNotes === '' || $quickFiles === []) {
                return redirect()->back()->withInput()->with('error', __('store.flash.quick_order_both_required'));
            }
            $quickImages = [];
            foreach ($quickFiles as $file) {
                $path = $file->store('quick-orders', 'public');
                if ($path) {
                    $quickImages[] = ['path' => $path, 'url' => Storage::disk('public')->url($path)];
                }
            }
            if ($quickImages === []) {
                return redirect()->back()->withInput()->with('error', __('store.flash.quick_order_both_required'));
            }
            $quickOrder = [
                'notes' => $quickNotes,
                'images' => $quickImages,
                'image_path' => $quickImages[0]['path'],
                'image_url' => $quickImages[0]['url'],
            ];
        }

        if (! $isQuickOrder) {
            // Varyasyonu olan ürünlerde tüm (kök) varyasyonların seçilmesi zorunlu
            $product->load('variations.options');
            $this->filterFabricVariationOptionsForProduct($product);
            $this->filterMoldModelVariationOptionsForProduct($product);
            $this->filterProductModelVariationOptionsForProduct($product);
            $this->filterSizeTableVariationOptionsForProduct($product);
            $this->filterPackagingVariationOptionsForProduct($product);
            $rootVariations = $product->variations
                ->filter(function ($variation) {
                    return $this->normalizeVariationLabel((string) ($variation->depends_on ?? '')) === ''
                        && $variation->options->isNotEmpty();
                })
                ->unique(fn ($variation) => $this->normalizeVariationLabel((string) $variation->name))
                ->values();
            if ($rootVariations->isNotEmpty()) {
                if (! is_array($variationData)) {
                    $variationData = [];
                }
                foreach ($rootVariations as $variation) {
                    $variationName = $this->normalizeVariationLabel((string) $variation->name);
                    if ($variationName === '') {
                        continue;
                    }
                    $selected = array_key_exists($variationName, $variationData)
                        && ! $this->variationValueIsBlank($variationData[$variationName]);
                    if (! $selected && (string) $variation->type === 'size_table' && $this->sizeQuantitiesHaveUnits($sizeQuantities)) {
                        $variationData[$variationName] = $this->sizeTableFallbackLabel($variation);
                        $selected = ! $this->variationValueIsBlank($variationData[$variationName]);
                    }
                    if (! $selected) {
                        return redirect()->back()->with('error', __('store.flash.select_option_named', ['name' => $variationName]));
                    }
                }
            }
        }

        $cart = $this->getCart();
        $alreadyInCart = collect($cart)->contains(
            fn ($row) => (int) ($row['product_id'] ?? 0) === (int) $product->id
        );
        $key = $this->cartKey((int) $product->id);
        $cart[$key] = [
            'product_id' => $product->id,
            'quantity' => $qty,
        ];
        if ($variationData !== null) {
            $cart[$key]['variation_data'] = $variationData;
        }
        if ($sizeQuantities !== null) {
            $cart[$key]['size_quantities'] = $sizeQuantities;
        }
        if ($quickOrder !== null) {
            $cart[$key]['quick_order'] = $quickOrder;
            if (is_array($cart[$key]['variation_data'] ?? null)) {
                $cart[$key]['variation_data']['quick_order'] = $quickOrder;
            }
        }
        session(['cart' => $cart]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['ok' => true, 'cart_count' => collect($cart)->sum('quantity')]);
        }

        $message = $alreadyInCart
            ? __('store.flash.cart_added_separate')
            : __('store.flash.cart_added');

        if ($isQuickOrder && $request->input('after_add') === 'checkout') {
            return redirect()->route('store.checkout')->with('success', $message);
        }

        return redirect()->route('store.cart')->with('success', $message);
    }

    public function updateCart(Request $request)
    {
        $request->validate([
            'items' => 'required|array',
            'items.*.cart_key' => 'required|string',
            'items.*.quantity' => 'required|integer|min:0',
        ]);
        $cart = $this->getCart();
        $productIds = array_unique(array_column($cart, 'product_id'));
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');
        foreach ($request->items as $item) {
            $key = $item['cart_key'];
            $qty = (int) $item['quantity'];
            if (isset($cart[$key])) {
                $product = $products->get($cart[$key]['product_id'] ?? 0);
                $minOrder = $product ? $product->getMinimumOrderQuantity() : 1;
                if ($qty > 0) {
                    if ($qty < $minOrder) {
                        return redirect()->route('store.cart')->with('error', __('store.flash.min_qty_named', [
                            'name' => $product?->localized_name ?? __('store.generic.product'),
                            'min' => $minOrder,
                        ]));
                    }
                    $cart[$key]['quantity'] = $qty;
                } else {
                    unset($cart[$key]);
                }
            }
        }
        session(['cart' => $cart]);

        return redirect()->route('store.cart')->with('success', __('store.flash.cart_updated'));
    }

    public function removeFromCart(Request $request, string $cartKey)
    {
        $cart = $this->getCart();
        unset($cart[$cartKey]);
        session(['cart' => $cart]);

        return redirect()->route('store.cart')->with('success', __('store.flash.cart_removed'));
    }

    public function clearCart(Request $request): RedirectResponse
    {
        session()->forget('cart');

        return redirect()->route('store.cart')->with('success', __('store.flash.cart_cleared'));
    }

    public function checkout(): View|\Illuminate\Http\RedirectResponse
    {
        $cartItems = $this->getCartItems();
        if ($cartItems->isEmpty()) {
            return redirect()->route('home')->with('info', __('store.flash.cart_empty'));
        }
        $cartTotal = $cartItems->sum('subtotal');
        $cartCount = $cartItems->sum('quantity');

        $currencies = $this->getCurrenciesForCurrentUser();
        $selectedCurrencyCode = request('currency', session('store_currency', 'TRY'));
        $selectedCurrency = $currencies->firstWhere('code', $selectedCurrencyCode) ?? $currencies->first() ?? Currency::getDefault();
        if ($selectedCurrency) {
            session(['store_currency' => $selectedCurrency->code]);
        }

        $shippingMethods = ShippingMethod::active()->orderBy('sort_order')->get();
        $bankAccounts = BankAccount::active()->orderBy('sort_order')->get();

        return view('store.checkout', compact('cartItems', 'cartTotal', 'cartCount', 'selectedCurrency', 'currencies', 'shippingMethods', 'bankAccounts'));
    }

    public function placeOrder(Request $request)
    {
        $this->decodeFirewallSafeFields($request, [
            'customer_name',
            'customer_email',
            'customer_phone',
            'customer_address',
            'notes',
        ]);

        $cartItems = $this->getCartItems();
        if ($cartItems->isEmpty()) {
            return redirect()->route('home')->with('error', __('store.flash.cart_empty_checkout'));
        }

        $shippingMethods = ShippingMethod::active()->orderBy('sort_order')->get();
        $bankAccounts = BankAccount::active()->orderBy('sort_order')->get();
        $cartTotal = $cartItems->sum('subtotal');
        $rules = [
            'customer_name' => 'required|string|max:255',
            'customer_email' => 'required|email',
            'customer_phone' => 'nullable|string|max:50',
            'customer_address' => 'nullable|string|max:500',
            'payment_method' => 'required|in:havale',
            'notes' => 'nullable|string|max:1000',
        ];
        if ($shippingMethods->isNotEmpty()) {
            $rules['shipping_method_id'] = 'required|exists:shipping_methods,id';
        }
        if ($bankAccounts->isNotEmpty()) {
            $rules['bank_account_id'] = 'required|exists:bank_accounts,id';
        }
        $request->validate($rules);

        $shippingMethod = null;
        $shippingCost = 0.0;
        if ($shippingMethods->isNotEmpty()) {
            $shippingMethod = ShippingMethod::find($request->shipping_method_id);
            if ($shippingMethod && $shippingMethod->is_active) {
                $shippingCost = $shippingMethod->getCostForCartTotal($cartTotal);
            }
        }
        $total = $cartTotal + $shippingCost;

        DB::beginTransaction();
        try {
            $bankAccountId = null;
            if ($bankAccounts->isNotEmpty()) {
                $selectedBank = BankAccount::where('id', $request->bank_account_id)->where('is_active', true)->first();
                $bankAccountId = $selectedBank?->id;
            }

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'user_id' => $request->user()?->id,
                'customer_name' => $request->customer_name,
                'customer_email' => $request->customer_email,
                'customer_phone' => $request->customer_phone,
                'customer_address' => $request->customer_address,
                'payment_method' => 'havale',
                'bank_account_id' => $bankAccountId,
                'status' => 'pending',
                'total' => $total,
                'shipping_method_id' => $shippingMethod?->id,
                'shipping_cost' => $shippingCost,
                'notes' => $request->notes,
                'locale' => (function () use ($request): string {
                    $user = $request->user();
                    if ($user instanceof \App\Models\User) {
                        $preferred = $user->notificationLocale();
                        if (\App\Support\StoreLocale::isSupported($preferred)) {
                            return $preferred;
                        }
                    }

                    return \App\Support\StoreLocale::isSupported(app()->getLocale())
                        ? app()->getLocale()
                        : 'tr';
                })(),
            ]);

            foreach ($cartItems as $item) {
                $unitTry = (float) $item->unit_price_try;
                $variationData = $item->variation_data ?? [];
                if (! empty($item->size_quantities)) {
                    $variationData['size_quantities'] = $item->size_quantities;
                }
                if (! empty($item->quick_order)) {
                    $variationData['quick_order'] = $item->quick_order;
                }
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item->product->id,
                    'product_name' => (string) $item->product->name,
                    'price' => round($unitTry, 2),
                    'quantity' => (int) $item->quantity,
                    'subtotal' => round((float) $item->subtotal, 2),
                    'variation_data' => ! empty($variationData) ? $variationData : null,
                ]);
            }

            DB::commit();
            session()->forget('cart');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Sipariş oluşturma hatası', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $errorMessage = __('store.flash.order_error');
            if (config('app.debug')) {
                $errorMessage .= ' ' . $e->getMessage();
            }

            return redirect()->route('store.checkout')->with('error', $errorMessage)->withInput();
        }

        $this->sendPendingOrderEmails($order);

        return redirect()->route('store.order-confirmation', $order)->with('success', __('store.flash.order_placed'));
    }

    /**
     * Sipariş (bekliyor) e-postaları: müşteri + yöneticiler. Hata siparişi bozmaz.
     */
    private function sendPendingOrderEmails(Order $order): void
    {
        try {
            $order->load('items');
        } catch (\Throwable $e) {
            Log::error('Sipariş e-postası için sipariş yüklenemedi', ['order_id' => $order->id, 'message' => $e->getMessage()]);

            return;
        }

        $customerEmail = trim((string) $order->customer_email);
        if ($customerEmail !== '' && filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($customerEmail)->send(new OrderPendingCustomerMail($order));
            } catch (\Throwable $e) {
                Log::error('Müşteri sipariş e-postası gönderilemedi', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'to' => $customerEmail,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        try {
            $adminRecipients = OrderPendingMailData::adminRecipients();
            if ($adminRecipients === []) {
                Log::warning('Sipariş yönetici e-postası için alıcı bulunamadı', ['order_id' => $order->id]);

                return;
            }
            Mail::to($adminRecipients)->send(new OrderPendingAdminMail($order));
        } catch (\Throwable $e) {
            Log::error('Yönetici sipariş e-postası gönderilemedi', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function orderConfirmation(string $locale, Order $order): View
    {
        abort_unless($order->isAccessibleBy(auth()->user()), 403);

        $order->load(['items', 'shippingMethod', 'bankAccount']);

        $currencies = $this->getCurrenciesForCurrentUser();
        $selectedCurrencyCode = request('currency', session('store_currency', 'TRY'));
        $selectedCurrency = $currencies->firstWhere('code', $selectedCurrencyCode) ?? $currencies->first() ?? Currency::getDefault();
        if ($selectedCurrency) {
            session(['store_currency' => $selectedCurrency->code]);
        }

        return view('store.order-confirmation', compact('order', 'selectedCurrency', 'currencies'));
    }

    /**
     * @param  list<string>  $fields
     */
    private function decodeFirewallSafeFields(Request $request, array $fields): void
    {
        $decoded = [];
        foreach ($fields as $field) {
            if ($request->exists($field)) {
                $decoded[$field] = FirewallSafeBody::decode($request->input($field));
            }
        }
        if ($decoded !== []) {
            $request->merge($decoded);
        }
    }

    /** Bayi başvuru sayfası: Neden Bayi + form. */
    public function dealerRegistrationPage(): View
    {
        return view('store.bayi-ol');
    }
}
