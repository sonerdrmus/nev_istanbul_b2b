<?php

namespace App\Models;

use App\Support\LocaleContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExtraVariationOption extends Model
{
    protected $fillable = [
        'extra_variation_id',
        'label',
        'label_en',
        'label_it',
        'sort_order',
    ];

    public function extraVariation(): BelongsTo
    {
        return $this->belongsTo(ExtraVariation::class);
    }

    public function getLocalizedLabelAttribute(): string
    {
        return LocaleContent::display($this->label, $this->label_en, $this->label_it);
    }
}
