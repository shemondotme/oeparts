<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\AdminUi;
use App\Models\Manufacturer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\OrderService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * The parts on an order. They can be changed in every order status: pick a part from the catalogue (OEM search)
 * or type a custom line, change quantity and price, remove a line. After each change the subtotal, the VAT and the
 * grand total follow; "Recalculate shipping, discount & VAT" re-derives the rest from the destination, method and coupon.
 */
class OrderItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $recordTitleAttribute = 'oem_number_snapshot';

    protected static bool $isReadOnly = false;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Forms\Components\Select::make('product_id')
                    ->label('Part from the catalogue')
                    ->placeholder('Search by OEM number — or leave empty for a custom line')
                    ->searchable()
                    ->native(false)
                    ->live()
                    ->columnSpanFull()
                    ->getSearchResultsUsing(fn (string $search): array => OrderResource::searchProducts($search))
                    ->getOptionLabelUsing(fn ($value): ?string => OrderResource::productLabel(Product::with(['manufacturer', 'condition'])->find($value)))
                    ->afterStateUpdated(function ($state, Set $set): void {
                        $product = $state ? Product::with(['manufacturer', 'condition'])->whereKey($state)->first() : null;
                        if (! $product) {
                            return;
                        }

                        $set('oem_number_snapshot', $product->oem_number);
                        $manufacturer = $product->manufacturer;
                        $set('manufacturer_snapshot', $manufacturer instanceof Manufacturer ? AdminUi::localizedName($manufacturer->name) : '');
                        $set('condition_snapshot', $product->condition->slug ?? '');
                        $set('unit_price', number_format((float) $product->price, 2, '.', ''));
                    })
                    ->helperText('Choosing a part fills in the details and the current catalogue price. You can still change any of them.'),
                Forms\Components\TextInput::make('oem_number_snapshot')
                    ->label('OEM Number')
                    ->required()
                    ->maxLength(100),
                Forms\Components\TextInput::make('manufacturer_snapshot')
                    ->label('Manufacturer')
                    ->required()
                    ->maxLength(100),
                Forms\Components\TextInput::make('condition_snapshot')
                    ->label('Condition')
                    ->required()
                    ->maxLength(50),
                Forms\Components\TextInput::make('quantity')
                    ->label('Quantity')
                    ->required()
                    ->default(1)
                    ->numeric()
                    ->integer()
                    ->minValue(1),
                Forms\Components\TextInput::make('unit_price')
                    ->label('Unit Price')
                    ->required()
                    ->numeric()
                    ->minValue(0)
                    ->step(0.01)
                    ->prefix('€')
                    ->helperText('Line total, subtotal, VAT and the order total are recalculated automatically on save.'),
                Forms\Components\TextInput::make('cost_price')
                    ->label('Cost price (internal)')
                    ->numeric()
                    ->minValue(0)
                    ->step(0.01)
                    ->prefix('€')
                    ->helperText('What this part cost you per unit. Only used for the margin below; never shown to the customer.'),
                Forms\Components\Toggle::make('adjust_stock')
                    ->label('Take this part out of stock (it is sold)')
                    ->default(true)
                    ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && filled($get('product_id')))
                    ->dehydrated(true)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return AdminUi::configureTable($table)->recordTitleAttribute('oem_number_snapshot')
            ->columns([
                AdminUi::oemColumn('oem_number_snapshot'),
                Tables\Columns\TextColumn::make('manufacturer_snapshot')
                    ->label('Manufacturer'),
                Tables\Columns\TextColumn::make('condition_snapshot')
                    ->label('Condition')
                    ->badge(),
                Tables\Columns\TextColumn::make('quantity')
                    ->label('Qty')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('shipped')
                    ->label('Shipped')
                    ->getStateUsing(fn ($record): string => $record->shippedQuantity().' / '.$record->quantity)
                    ->badge()
                    ->color(fn ($record): string => match (true) {
                        $record->shippedQuantity() >= $record->quantity => 'success',
                        $record->shippedQuantity() > 0 => 'warning',
                        default => 'gray',
                    })
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('unit_price')
                    ->label('Unit Price')
                    ->getStateUsing(fn ($record): string => format_money($record->unit_price))
                    ->alignEnd()
                    ->fontMono(),
                Tables\Columns\TextColumn::make('total_price')
                    ->label('Total')
                    ->getStateUsing(fn ($record): string => format_money($record->total_price))
                    ->alignEnd()
                    ->fontMono(),
                Tables\Columns\TextColumn::make('cost_price')
                    ->label('Margin')
                    ->getStateUsing(fn ($record): string => $record->margin() === null
                        ? '—'
                        : format_money($record->margin()).($record->marginPercent() !== null ? " ({$record->marginPercent()}%)" : ''))
                    ->color(fn ($record): string => $record->margin() !== null && bccomp($record->margin(), '0', 2) < 0 ? 'danger' : 'gray')
                    ->alignEnd()
                    ->fontMono(),
            ])
            ->headerActions([
                Actions\CreateAction::make()
                    ->visible(fn (): bool => OrderResource::adminCan('edit order amounts'))
                    ->label('Add part')
                    ->using(function (array $data): OrderItem {
                        $adjustStock = ! empty($data['adjust_stock']);
                        unset($data['adjust_stock']);

                        /** @var OrderItem $item */
                        $item = $this->order()->items()->create(self::withComputedTotal($data));

                        if ($adjustStock && $item->product_id) {
                            Product::whereKey($item->product_id)->update(['is_in_stock' => false]);
                        }

                        return $item;
                    })
                    ->after(fn () => $this->recalculateOwnerTotals()),
                Actions\Action::make('recalculateAll')
                    ->visible(fn (): bool => OrderResource::adminCan('edit order amounts'))
                    ->label('Recalculate shipping, discount & VAT')
                    ->icon('heroicon-o-calculator')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Recalculate all totals')
                    ->modalDescription('Subtotal, discount (coupon rules), shipping (method rate and free threshold) and VAT (destination, VAT-exempt) are worked out again from the items. Amounts you typed by hand are replaced.')
                    ->action(function (): void {
                        $order = $this->order();
                        app(OrderService::class)->recalculateTotals($order->refresh(), 'full');
                        $this->notifyTotals($order->refresh());
                    }),
            ])
            ->recordActions([
                Actions\EditAction::make()
                    ->visible(fn (): bool => OrderResource::adminCan('edit order amounts'))
                    ->mutateFormDataUsing(fn (array $data): array => self::withComputedTotal(collect($data)->except('adjust_stock')->all()))
                    ->after(fn () => $this->recalculateOwnerTotals()),
                Actions\DeleteAction::make()
                    ->visible(fn (): bool => OrderResource::adminCan('edit order amounts'))
                    ->schema([
                        Forms\Components\Toggle::make('return_stock')
                            ->label('Put the part back in stock')
                            ->default(true)
                            ->helperText('Only for parts picked from the catalogue.'),
                    ])
                    ->before(function (OrderItem $record, array $data): void {
                        if (! empty($data['return_stock']) && $record->product_id) {
                            Product::whereKey($record->product_id)->update(['is_in_stock' => true]);
                        }
                    })
                    ->after(fn () => $this->recalculateOwnerTotals()),
            ]);
    }

    /**
     * Line total is always derived — never hand-typed (bcmath).
     */
    private static function withComputedTotal(array $data): array
    {
        $data['total_price'] = bcmul((string) $data['quantity'], (string) $data['unit_price'], 2);

        return $data;
    }

    private function recalculateOwnerTotals(): void
    {
        $order = $this->order();

        app(OrderService::class)->recalculateTotals($order->refresh(), 'items_vat');

        $this->notifyTotals($order->refresh());
    }

    private function notifyTotals(Order $order): void
    {
        Notification::make()
            ->title('Order totals recalculated')
            ->body('Subtotal, VAT and grand total now reflect the items. New total: '.format_money($order->grand_total))
            ->success()
            ->send();

        // The order form above shows these figures; tell it, so Save never writes the old numbers back.
        $this->dispatch('refreshOrderForm');
    }

    /** The order this list belongs to. */
    private function order(): Order
    {
        $order = $this->getOwnerRecord();

        if (! $order instanceof Order) {
            throw new \LogicException('This list belongs to an order.');
        }

        return $order;
    }
}
