<?php

namespace App\Models;

use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class InterfacePopup extends Model
{
    protected $table = 'interface_popups';

    protected $fillable = [
        'title',
        'image_path',
        'display_width',
        'display_height',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'display_width' => 'integer',
            'display_height' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(InterfacePopupRule::class, 'popup_id')->orderBy('sort_order')->orderBy('id');
    }

    public function getImageUrlAttribute(): string
    {
        return filled($this->image_path) ? MediaUrl::public($this->image_path) : '';
    }

    /**
     * Mağaza ürün sayfası için aktif popup + kural payload'ı.
     *
     * @return list<array{
     *     rule_id: int,
     *     popup_id: int,
     *     title: string,
     *     image_url: string,
     *     width: int|null,
     *     height: int|null,
     *     trigger_type: string,
     *     product_id: int|null,
     *     variation_type: string|null,
     *     variation_name: string|null,
     *     option_id: int|null,
     *     option_value: string|null
     * }>
     */
    public static function storefrontRulesForProduct(?int $productId): array
    {
        if (! \App\Support\SchemaInfo::hasTable('interface_popups')
            || ! \App\Support\SchemaInfo::hasTable('interface_popup_rules')) {
            return [];
        }

        /** @var Collection<int, InterfacePopupRule> $rules */
        $rules = InterfacePopupRule::query()
            ->with('popup')
            ->where('is_active', true)
            ->whereHas('popup', fn ($q) => $q->where('is_active', true)->whereNotNull('image_path')->where('image_path', '!=', ''))
            ->when(
                $productId !== null,
                fn ($q) => $q->where(function ($inner) use ($productId) {
                    $inner->whereNull('product_id')->orWhere('product_id', $productId);
                }),
                fn ($q) => $q->whereNull('product_id'),
            )
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $payload = [];
        foreach ($rules as $rule) {
            $popup = $rule->popup;
            if (! $popup || ! filled($popup->image_path)) {
                continue;
            }
            $payload[] = [
                'rule_id' => (int) $rule->id,
                'popup_id' => (int) $popup->id,
                'title' => (string) $popup->title,
                'image_url' => MediaUrl::public($popup->image_path),
                'width' => $popup->display_width,
                'height' => $popup->display_height,
                'trigger_type' => (string) $rule->trigger_type,
                'product_id' => $rule->product_id !== null ? (int) $rule->product_id : null,
                'variation_type' => filled($rule->variation_type) ? (string) $rule->variation_type : null,
                'variation_name' => filled($rule->variation_name) ? trim((string) $rule->variation_name) : null,
                'option_id' => $rule->option_id !== null ? (int) $rule->option_id : null,
                'option_value' => filled($rule->option_value) ? (string) $rule->option_value : null,
            ];
        }

        return $payload;
    }
}
