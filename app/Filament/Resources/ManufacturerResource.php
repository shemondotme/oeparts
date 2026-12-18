<?php

namespace App\Filament\Resources;

use App\Filament\Forms\Components\MediaPicker;
use App\Filament\Resources\ManufacturerResource\Pages;
use App\Filament\Resources\ManufacturerResource\RelationManagers\CarModelsRelationManager;
use App\Filament\Resources\ManufacturerResource\RelationManagers\ProductsRelationManager;
use App\Filament\Support\AdminUi;
use App\Filament\Support\SeoFormFields;
use App\Models\Manufacturer;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ManufacturerResource extends Resource
{
    protected static ?string $model = Manufacturer::class;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-building-office-2';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Catalog';
    }

    public static function getNavigationSort(): ?int
    {
        return 15;
    }

    public static function getRecordTitleAttribute(): ?string
    {
        // `name` is a JSON multilang array — returning it raw makes
        // getRecordTitle() fatal (must be string). Resolved below instead.
        return null;
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        if (! $record instanceof Manufacturer) {
            return null;
        }

        return AdminUi::localizedName($record->name);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'xl' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Group::make()
                            ->columnSpan(['default' => 1, 'xl' => 2])
                            ->schema([
                                Section::make('Brand Identity')
                                    ->description('How this manufacturer appears in the catalog and storefront.')
                                    ->icon('heroicon-o-building-office-2')
                                    ->schema([
                                        AdminUi::translatableTabs('Names', [
                                            'name' => [
                                                'label' => 'Manufacturer Name',
                                                'placeholder' => 'e.g. Bosch, Continental, ZF',
                                                'required' => true,
                                                'maxLength' => 200,
                                                'helperText' => 'English name is required and used as the default fallback.',
                                                'slugSync' => true,
                                            ],
                                        ], slugSyncTarget: 'slug'),
                                        Forms\Components\TextInput::make('slug')
                                            ->label(__('admin.url_slug'))
                                            ->placeholder('e.g. bosch, continental')
                                            ->helperText('Used in manufacturer page URLs (e.g. /manufacturers/bosch). Auto-filled from the English name.')
                                            ->required()
                                            ->maxLength(200)
                                            ->unique(ignoreRecord: true)
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('Brand page text')
                                    ->icon('heroicon-o-document-text')
                                    ->description('The introduction shown at the top of this brand\'s page. Real, unique text here is what turns a bare parts list into a page worth ranking. Leave a language empty to keep the standard line.')
                                    ->collapsible()
                                    ->schema([
                                        AdminUi::translatableTabs('Intro', [
                                            'intro' => [
                                                'label' => 'Introduction',
                                                'type' => 'textarea',
                                                'rows' => 6,
                                                'required' => false,
                                                'helperText' => 'Plain text; separate paragraphs with a blank line. Each language is optional and is shown only on its own language\'s page.',
                                            ],
                                        ]),
                                    ]),

                                Section::make('SEO & Meta')
                                    ->icon('heroicon-o-globe-alt')
                                    ->description('Custom search-result title and description for this brand page. Empty = the automatic title/description from SEO settings.')
                                    ->collapsible()
                                    ->schema([
                                        SeoFormFields::localizedMetaTabs([
                                            'url' => fn ($get, string $code): string => url('/'.$code.'/brand/'.(trim((string) $get('slug')) ?: 'brand-slug')),
                                            'title' => function ($get, string $code): string {
                                                $brand = trim((string) ($get("name.$code") ?: $get('name.en'))) ?: 'Brand';
                                                // The template is a per-locale setting; settings_trans() only
                                                // reads the CURRENT locale, but this preview is per tab.
                                                $raw = settings('seo.brand_title_template', '');
                                                $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
                                                $template = trim((string) (is_array($decoded) ? ($decoded[$code] ?? $decoded['en'] ?? '') : $raw));

                                                return $template !== ''
                                                    ? str_replace('{brand}', $brand, $template)
                                                    : $brand.' · '.__('manufacturer.meta_genuine_oem_parts', [], $code).' · '.settings('general.site_name', 'OeParts');
                                            },
                                            'description' => fn ($get, string $code): string => __('manufacturer.meta_description_show', [
                                                'brand' => trim((string) ($get("name.$code") ?: $get('name.en'))) ?: 'Brand',
                                            ], $code),
                                        ]),
                                    ]),

                                Section::make('Advanced SEO')
                                    ->icon('heroicon-o-magnifying-glass-circle')
                                    ->description('Canonical URL, social sharing preview, and search-engine indexing directives for this page.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->relationship('seoMeta')
                                    ->schema([
                                        Forms\Components\TextInput::make('canonical_url')
                                            ->label(__('admin.canonical_url'))
                                            ->url()
                                            ->maxLength(500)
                                            ->nullable()
                                            ->columnSpanFull()
                                            ->helperText('The preferred URL for this page. Leave empty to use the default URL.'),
                                        Forms\Components\TextInput::make('og_title')
                                            ->label(__('admin.open_graph_title'))
                                            ->maxLength(255)
                                            ->nullable()
                                            ->helperText('The title shown when the page is shared. Empty = an automatic one.'),
                                        Forms\Components\Textarea::make('og_description')
                                            ->label(__('admin.open_graph_description'))
                                            ->rows(2)
                                            ->nullable()
                                            ->helperText('The description shown when the page is shared. Empty = an automatic one.'),
                                        MediaPicker::make('og_image_id')
                                            ->label(__('admin.open_graph_image'))
                                            ->folder('seo')
                                            ->helperText('The image shown when the page is shared. Empty = the brand logo (or the site-wide default).'),
                                        Forms\Components\Select::make('robots')
                                            ->label(__('admin.robots_directive'))
                                            ->options([
                                                'index,follow' => 'Index, Follow',
                                                'noindex,follow' => 'No Index, Follow',
                                                'index,nofollow' => 'Index, No Follow',
                                                'noindex,nofollow' => 'No Index, No Follow',
                                            ])
                                            ->native(false)
                                            ->nullable()
                                            // Saving creates the seo_meta row on EVERY save; without this default the
                                            // form submits an explicit NULL for the NOT NULL column.
                                            ->default('index,follow')
                                            ->helperText('"No Index" keeps this page out of search results (and out of the sitemap).'),
                                        SeoFormFields::socialPreview('The brand logo (or the site-wide default image) is shared'),
                                    ])->columns(2),
                            ]),

                        Group::make()
                            ->columnSpan(['default' => 1, 'xl' => 1])
                            ->schema([
                                Section::make('Settings')
                                    ->icon('heroicon-o-cog-6-tooth')
                                    ->description('Logo, country, OEM verification, and display settings.')
                                    ->schema([
                                        MediaPicker::make('logo_id')
                                            ->label(__('admin.brand_logo'))
                                            ->folder('brands')
                                            ->helperText('Choose or upload the manufacturer logo from the media library.'),
                                        Forms\Components\Select::make('country_code')
                                            ->label(__('admin.country_of_origin'))
                                            ->options(config('countries', []))
                                            ->searchable()
                                            ->native(false)
                                            // The column is NOT NULL (migration
                                            // 2026_03_26_100012, string('country_code', 2)
                                            // with no ->nullable()) — the form's own
                                            // ->nullable() let an admin submit with no
                                            // country selected and hit a raw SQLSTATE
                                            // NOT NULL constraint failure instead of a
                                            // friendly Filament validation message,
                                            // confirmed live via a real create attempt.
                                            ->required()
                                            ->helperText('Primary country associated with this manufacturer.'),
                                        Forms\Components\Toggle::make('is_verified_oem')
                                            ->label(__('admin.verified_oem_manufacturer'))
                                            ->helperText('Shows a verified trust badge on the storefront. Indicates genuine OEM parts supplier.')
                                            ->default(false),
                                        Forms\Components\Toggle::make('is_active')
                                            ->label(__('admin.manufacturer_active'))
                                            ->helperText('Inactive manufacturers are hidden from the storefront and product search.')
                                            ->default(true),
                                        Forms\Components\TextInput::make('sort_order')
                                            ->label(__('admin.display_order'))
                                            ->numeric()
                                            ->default(0)
                                            ->minValue(0)
                                            ->helperText('Lower numbers appear first in manufacturer listings.'),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return AdminUi::configureTable($table)
            ->modifyQueryUsing(fn ($query) => $query->with('logo'))
            ->columns([
                Tables\Columns\ImageColumn::make('logo.file_url')
                    ->label(__('admin.logo'))
                    ->circular()
                    ->size(40)
                    // Not a second link to the row: an image link has no text for a screen reader (the name next to it
                    // already opens the record).
                    ->disabledClick()
                    ->extraImgAttributes(fn (Manufacturer $record): array => ['alt' => AdminUi::localizedName($record->name)]),
                Tables\Columns\TextColumn::make('name')
                    ->label(__('admin.manufacturer'))
                    ->getStateUsing(fn (Manufacturer $record): string => AdminUi::localizedName($record->name))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function ($q) use ($search) {
                            foreach (array_keys(AdminUi::LOCALES) as $code) {
                                $q->orWhere("name->{$code}", 'like', "%{$search}%");
                            }
                        });
                    })
                    ->sortable()
                    ->weight(FontWeight::Medium)
                    ->description(fn (Manufacturer $record): ?string => $record->slug ?: null)
                    ->limit(28),
                Tables\Columns\TextColumn::make('country_code')
                    ->label(__('admin.country'))
                    ->badge()
                    ->placeholder('—')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('products_count')
                    ->label(__('admin.products'))
                    // One cached GROUP BY for all manufacturers instead of a per-row COUNT
                    // over the products table (~4 s on every list load).
                    ->getStateUsing(fn (Manufacturer $record): int => $record->products_count)
                    ->fontMono()
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('is_verified_oem')
                    ->label(__('admin.oem'))
                    ->badge()
                    ->alignCenter()
                    ->toggleable()
                    ->getStateUsing(fn (Manufacturer $record): string => $record->is_verified_oem ? 'Verified' : 'Standard')
                    ->color(fn (string $state): string => $state === 'Verified' ? 'success' : 'gray')
                    ->icon(fn (string $state): string => $state === 'Verified' ? 'heroicon-o-check-badge' : 'heroicon-o-minus'),
                Tables\Columns\TextColumn::make('is_active')
                    ->label(__('admin.active'))
                    ->badge()
                    ->alignCenter()
                    ->getStateUsing(fn (Manufacturer $record): string => $record->is_active ? 'Active' : 'Inactive')
                    ->color(fn (string $state): string => $state === 'Active' ? 'success' : 'gray')
                    ->icon(fn (string $state): string => $state === 'Active' ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle'),
                Tables\Columns\TextColumn::make('sort_order')
                    ->label(__('admin.sort'))
                    ->fontMono()
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('admin.manufacturer_status'))
                    ->placeholder('All')
                    ->trueLabel('Active Only')
                    ->falseLabel('Inactive Only')
                    ->columnSpan(1),
                Tables\Filters\TernaryFilter::make('is_verified_oem')
                    ->label(__('admin.oem_verification'))
                    ->placeholder('All')
                    ->trueLabel('Verified OEM')
                    ->falseLabel('Not Verified')
                    ->columnSpan(1),
                Tables\Filters\Filter::make('created_at')
                    ->label(__('admin.date_added'))
                    ->form([
                        Forms\Components\DatePicker::make('created_from')
                            ->label(__('admin.added_after'))
                            ->placeholder('Select start date'),
                        Forms\Components\DatePicker::make('created_until')
                            ->label(__('admin.added_before'))
                            ->placeholder('Select end date'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['created_from'], fn ($q) => $q->whereDate('created_at', '>=', $data['created_from']))
                            ->when($data['created_until'], fn ($q) => $q->whereDate('created_at', '<=', $data['created_until']));
                    })
                    ->columns(2)
                    ->columnSpan(2),
            ])
            ->filtersFormColumns(2)
            ->actions(AdminUi::recordActions())
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    AdminUi::impactBulkAction(
                        name: 'bulkActivate',
                        label: 'Activate',
                        color: 'success',
                        icon: 'heroicon-o-check-circle',
                        summary: fn ($record): ?array => $record->is_active
                            ? null
                            : [
                                'key' => AdminUi::localizedName($record->name),
                                'old' => 'Inactive',
                                'new' => 'Active',
                            ],
                        action: fn ($records) => $records->each->update(['is_active' => true]),
                    ),
                    AdminUi::impactBulkAction(
                        name: 'bulkDeactivate',
                        label: 'Deactivate',
                        color: 'danger',
                        icon: 'heroicon-o-x-circle',
                        summary: fn ($record): ?array => ! $record->is_active
                            ? null
                            : [
                                'key' => AdminUi::localizedName($record->name),
                                'old' => 'Active',
                                'new' => 'Inactive',
                            ],
                        action: fn ($records) => $records->each->update(['is_active' => false]),
                    ),
                    AdminUi::exportCsvBulkAction('Export Manufacturers', [
                        'name' => 'Name',
                        'country_code' => 'Country',
                        'products_count' => 'Products',
                        'is_active' => 'Active',
                        'is_verified_oem' => 'Verified OEM',
                    ]),
                    Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->reorderable('sort_order')
            ->defaultSort('sort_order', 'asc')
            ->emptyStateIcon('heroicon-o-building-office-2')
            ->emptyStateHeading('No manufacturers added yet')
            ->emptyStateDescription('Add OEM brands to organize your parts catalog and enable manufacturer-based filtering.');
    }

    public static function getRelations(): array
    {
        return [
            ProductsRelationManager::class,
            CarModelsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListManufacturers::route('/'),
            'create' => Pages\CreateManufacturer::route('/create'),
            'view' => Pages\ViewManufacturer::route('/{record}'),
            'edit' => Pages\EditManufacturer::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        // 'name.en' removed — see ProductResource::getGloballySearchableAttributes()
        // for the details. Filament's dot notation means
        // relationship.column, never JSON-column.key; 'name.en' made every
        // search throw (Manufacturer has no name() relationship).
        return ['slug'];
    }

    public static function modifyGlobalSearchQuery(Builder $query, string $search): void
    {
        $query->orWhere('name->en', 'like', "%{$search}%");
    }
}
