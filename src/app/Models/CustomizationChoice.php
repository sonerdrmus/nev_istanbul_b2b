<?php

namespace App\Models;

use App\Support\LocaleContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomizationChoice extends Model
{
    public const NONE_LABEL = 'Hiçbirini istemiyorum';

    protected $fillable = [
        'title',
        'title_en',
        'title_it',
        'description',
        'description_en',
        'description_it',
        'allows_multiple',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'allows_multiple' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function options(): HasMany
    {
        return $this->hasMany(CustomizationChoiceOption::class)->orderBy('sort_order')->orderBy('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CustomizationChoiceAssignment::class);
    }

    public function getLocalizedTitleAttribute(): string
    {
        return LocaleContent::display($this->title, $this->title_en, $this->title_it);
    }

    public function getLocalizedDescriptionAttribute(): string
    {
        return LocaleContent::display(
            $this->description,
            $this->description_en,
            $this->description_it,
        );
    }
}
