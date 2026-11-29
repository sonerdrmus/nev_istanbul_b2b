<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterfacePopupRule extends Model
{
    public const TRIGGER_ENTER_VARIATION = 'enter_variation';

    public const TRIGGER_SELECT_OPTION = 'select_option';

    protected $table = 'interface_popup_rules';

    protected $fillable = [
        'popup_id',
        'trigger_type',
        'product_id',
        'variation_type',
        'variation_name',
        'option_id',
        'option_value',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'option_id' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function popup(): BelongsTo
    {
        return $this->belongsTo(InterfacePopup::class, 'popup_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(ProductVariationOption::class, 'option_id');
    }

    /**
     * @return array<string, string>
     */
    public static function triggerTypeOptions(): array
    {
        return [
            self::TRIGGER_ENTER_VARIATION => 'Varyasyon adımına geçilince',
            self::TRIGGER_SELECT_OPTION => 'Varyasyon seçeneği seçilince',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function variationTypeOptions(): array
    {
        return [
            'select' => 'Select',
            'color' => 'Renk',
            'fabric' => 'Kumaş Türü',
            'label_type' => 'Etiket Türü',
            'certificate_type' => 'Sertifika Türü',
            'mold_model_type' => 'Kalıp Modeli',
            'model_type' => 'Model',
            'delivery_type' => 'Teslimat Seçenekleri',
            'packaging_type' => 'Ambalaj Türü',
            'image' => 'Görsel',
            'size_table' => 'Beden Tablosu',
        ];
    }
}
