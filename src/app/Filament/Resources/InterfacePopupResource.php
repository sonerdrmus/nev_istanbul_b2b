<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InterfacePopupResource\Pages;
use App\Models\InterfacePopup;
use App\Models\InterfacePopupRule;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\ProductVariationOption;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ana menü bağlantısı {@see \App\Providers\Filament\AdminPanelProvider} içinde özelleştirilir.
 */
class InterfacePopupResource extends Resource
{
    protected static ?string $model = InterfacePopup::class;

    protected static ?string $navigationIcon = 'heroicon-o-window';

    protected static ?string $navigationGroup = 'Varyasyon yönetimi';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'Pop-up';

    protected static ?string $pluralModelLabel = 'Pop-uplar';

    protected static ?string $navigationLabel = 'POP-UP Yönetimi';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Pop-up')
                    ->description('Mağazada varyasyon adımına geçildiğinde veya bir seçenek seçildiğinde gösterilecek görsel.')
                    ->schema([
                        Forms\Components\TextInput::make('title')
                            ->label('Başlık')
                            ->required()
                            ->maxLength(255)
                            ->helperText('Modal başlığında görünür.'),
                        Forms\Components\FileUpload::make('image_path')
                            ->label('Pop-up görseli')
                            ->directory('interface_popups')
                            ->visibility('public')
                            ->image()
                            ->imageEditor()
                            ->required()
                            ->helperText('Önerilen ölçü: 800×600 px (veya 4:3 / 16:9). Büyük görseller otomatik sığdırılır.'),
                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\TextInput::make('display_width')
                                    ->label('Görüntü genişliği (px)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(200)
                                    ->maxValue(1600)
                                    ->nullable()
                                    ->helperText('Boşsa varsayılan 800 px.'),
                                Forms\Components\TextInput::make('display_height')
                                    ->label('Görüntü yüksekliği (px)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(150)
                                    ->maxValue(1200)
                                    ->nullable()
                                    ->helperText('Opsiyonel; yalnızca bilgi / oran için.'),
                            ]),
                        Forms\Components\TextInput::make('sort_order')
                            ->label('Sıra')
                            ->numeric()
                            ->default(0)
                            ->helperText('Listede önce gelmesi için küçük sayı.'),
                        Forms\Components\Toggle::make('is_active')
                            ->label('Yayında')
                            ->default(true),
                    ])
                    ->columns(1),
                Forms\Components\Section::make('Kurallar')
                    ->description('Adım adım seçin: önce tetikleyici, sonra ürün, sonra varyasyon; seçenek yalnızca “seçenek seçilince” için açılır.')
                    ->schema([
                        Forms\Components\Repeater::make('rules')
                            ->relationship()
                            ->label('Tetikleyici kurallar')
                            ->reorderable()
                            ->reorderableWithButtons()
                            ->defaultItems(1)
                            ->addActionLabel('Kural ekle')
                            ->collapsible()
                            ->itemLabel(function (array $state): ?string {
                                $trigger = (string) ($state['trigger_type'] ?? '');
                                $labels = InterfacePopupRule::triggerTypeOptions();
                                $base = $labels[$trigger] ?? 'Yeni kural';
                                if (! empty($state['variation_name'])) {
                                    $base .= ' · '.$state['variation_name'];
                                }
                                if (! empty($state['option_value'])) {
                                    $base .= ' · '.$state['option_value'];
                                }

                                return $base;
                            })
                            ->schema(static::ruleSchema())
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => static::normalizeRuleData($data))
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => static::normalizeRuleData($data))
                            ->columns(1)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected static function normalizeRuleData(array $data): array
    {
        unset($data['ui_variation_id']);
        if (($data['trigger_type'] ?? '') === InterfacePopupRule::TRIGGER_ENTER_VARIATION) {
            $data['option_id'] = null;
            $data['option_value'] = null;
        }

        return $data;
    }

    /**
     * Basamaklı kural alanları: bir adım seçilmeden sonraki görünmez.
     *
     * @return array<int, Forms\Components\Component>
     */
    protected static function ruleSchema(): array
    {
        return [
            Forms\Components\Select::make('trigger_type')
                ->label('1) Ne zaman açılsın?')
                ->options(InterfacePopupRule::triggerTypeOptions())
                ->required()
                ->live()
                ->native(false)
                ->afterStateUpdated(function (Set $set): void {
                    $set('product_id', null);
                    $set('ui_variation_id', null);
                    $set('variation_name', null);
                    $set('variation_type', null);
                    $set('option_id', null);
                    $set('option_value', null);
                }),

            Forms\Components\Select::make('product_id')
                ->label('2) Ürün')
                ->helperText('Önce ürünü seçin; varyasyon listesi buna göre gelir.')
                ->options(fn (): array => Product::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->limit(500)
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->required()
                ->live()
                ->native(false)
                ->visible(fn (Get $get): bool => filled($get('trigger_type')))
                ->afterStateUpdated(function (Set $set): void {
                    $set('ui_variation_id', null);
                    $set('variation_name', null);
                    $set('variation_type', null);
                    $set('option_id', null);
                    $set('option_value', null);
                }),

            Forms\Components\Select::make('ui_variation_id')
                ->label('3) Varyasyon')
                ->helperText('Bu ürüne ait varyasyon adımlarından birini seçin.')
                ->options(function (Get $get): array {
                    $productId = (int) ($get('product_id') ?? 0);
                    if ($productId <= 0) {
                        return [];
                    }

                    return ProductVariation::query()
                        ->where('product_id', $productId)
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->get()
                        ->mapWithKeys(function (ProductVariation $variation) {
                            $typeLabel = InterfacePopupRule::variationTypeOptions()[$variation->type] ?? $variation->type;

                            return [$variation->id => trim($variation->name).' ('.$typeLabel.')'];
                        })
                        ->all();
                })
                ->searchable()
                ->required()
                ->live()
                ->native(false)
                ->dehydrated(false)
                ->visible(fn (Get $get): bool => filled($get('trigger_type')) && filled($get('product_id')))
                ->afterStateHydrated(function (Forms\Components\Select $component, Get $get): void {
                    $productId = (int) ($get('product_id') ?? 0);
                    $name = trim((string) ($get('variation_name') ?? ''));
                    $type = trim((string) ($get('variation_type') ?? ''));
                    if ($productId <= 0 || $name === '') {
                        return;
                    }
                    $id = ProductVariation::query()
                        ->where('product_id', $productId)
                        ->where('name', $name)
                        ->when($type !== '', fn (Builder $q) => $q->where('type', $type))
                        ->value('id');
                    if ($id) {
                        $component->state((int) $id);
                    }
                })
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    $set('option_id', null);
                    $set('option_value', null);
                    $variation = $state ? ProductVariation::query()->find((int) $state) : null;
                    $set('variation_name', $variation?->name);
                    $set('variation_type', $variation?->type);
                }),

            Forms\Components\Hidden::make('variation_name'),
            Forms\Components\Hidden::make('variation_type'),

            Forms\Components\Select::make('option_id')
                ->label('4) Seçenek')
                ->helperText('Bu varyasyonun altında hangi seçenek seçilince pop-up açılsın?')
                ->options(function (Get $get): array {
                    $variationId = (int) ($get('ui_variation_id') ?? 0);
                    if ($variationId <= 0) {
                        $productId = (int) ($get('product_id') ?? 0);
                        $name = trim((string) ($get('variation_name') ?? ''));
                        if ($productId > 0 && $name !== '') {
                            $variationId = (int) (ProductVariation::query()
                                ->where('product_id', $productId)
                                ->where('name', $name)
                                ->value('id') ?? 0);
                        }
                    }
                    if ($variationId <= 0) {
                        return [];
                    }

                    return ProductVariationOption::query()
                        ->where('product_variation_id', $variationId)
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->get()
                        ->mapWithKeys(fn (ProductVariationOption $opt) => [
                            $opt->id => ($opt->option_value ?: ('Seçenek #'.$opt->id)),
                        ])
                        ->all();
                })
                ->searchable()
                ->required(fn (Get $get): bool => ($get('trigger_type') ?? '') === InterfacePopupRule::TRIGGER_SELECT_OPTION)
                ->live()
                ->native(false)
                ->visible(fn (Get $get): bool => ($get('trigger_type') ?? '') === InterfacePopupRule::TRIGGER_SELECT_OPTION
                    && filled($get('product_id'))
                    && (filled($get('ui_variation_id')) || filled($get('variation_name'))))
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    $opt = $state ? ProductVariationOption::query()->find((int) $state) : null;
                    $set('option_value', $opt?->option_value);
                }),

            Forms\Components\Hidden::make('option_value'),

            Forms\Components\Toggle::make('is_active')
                ->label('Kural aktif')
                ->default(true)
                ->visible(fn (Get $get): bool => filled($get('trigger_type')) && filled($get('product_id')) && filled($get('variation_name'))),

            Forms\Components\TextInput::make('sort_order')
                ->label('Kural sırası')
                ->numeric()
                ->default(0)
                ->integer()
                ->visible(fn (Get $get): bool => filled($get('trigger_type')) && filled($get('product_id')) && filled($get('variation_name'))),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('image_path')
                    ->label('Görsel')
                    ->disk('public')
                    ->visibility('public')
                    ->height(48),
                Tables\Columns\TextColumn::make('title')
                    ->label('Başlık')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('rules_count')
                    ->label('Kural')
                    ->counts('rules')
                    ->badge()
                    ->color(fn ($state): string => (int) $state === 0 ? 'warning' : 'success'),
                Tables\Columns\TextColumn::make('display_width')
                    ->label('Genişlik')
                    ->formatStateUsing(fn ($state): string => $state ? $state.' px' : '—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('sort_order')
                    ->label('Sıra')
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Yayında')
                    ->boolean(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Güncellendi')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Yayında'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('rules');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInterfacePopups::route('/'),
            'create' => Pages\CreateInterfacePopup::route('/create'),
            'edit' => Pages\EditInterfacePopup::route('/{record}/edit'),
        ];
    }
}
