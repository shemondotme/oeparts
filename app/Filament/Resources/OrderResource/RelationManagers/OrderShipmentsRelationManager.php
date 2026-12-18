<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\AdminUi;
use App\Models\Carrier;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderShipment;
use App\Models\OrderShipmentItem;
use App\Services\OrderService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

/** Parcels of an order: split / partial shipments, each with its own carrier, tracking number and contents. */
class OrderShipmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'shipments';

    protected static ?string $title = 'Parcels';

    protected static ?string $recordTitleAttribute = 'tracking_number';

    protected static bool $isReadOnly = false;

    /** @return array<int, string> order_item_id => "OEM — open qty" for lines that still have something to ship */
    private function openLines(): array
    {
        $order = $this->order();

        return $order->items()->get()
            ->mapWithKeys(function (OrderItem $item): array {
                $open = $item->quantity - $item->shippedQuantity();

                return $open > 0 ? [$item->id => "{$item->oem_number_snapshot} — {$open} left to ship"] : [];
            })->all();
    }

    private function openQuantity(?int $itemId): int
    {
        if (! $itemId) {
            return 1;
        }
        $item = $this->order()->items()->find($itemId);

        return $item ? max(1, $item->quantity - $item->shippedQuantity()) : 1;
    }

    private function carrierOptions(): array
    {
        return Carrier::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('carrier_id')
                ->label('Carrier')
                ->options(fn (): array => $this->carrierOptions())
                ->searchable()->native(false),
            Forms\Components\TextInput::make('tracking_number')->label('Tracking number')->maxLength(100),
            Forms\Components\DateTimePicker::make('shipped_at')->label('Shipped on')->default(now())->seconds(false),
            Forms\Components\Textarea::make('note')->label('Note (internal)')->rows(2)->maxLength(500),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return AdminUi::configureTable($table)
            ->recordTitleAttribute('tracking_number')
            ->modifyQueryUsing(fn ($query) => $query->with(['carrier', 'items.orderItem']))
            ->columns([
                Tables\Columns\TextColumn::make('shipped_at')->label('Shipped')->dateTime('M j, Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('carrier.name')->label('Carrier')->default('—'),
                Tables\Columns\TextColumn::make('tracking_number')->label('Tracking')->fontFamily('mono')->copyable()->default('—'),
                Tables\Columns\TextColumn::make('contents')
                    ->label('Contents')
                    ->getStateUsing(fn (OrderShipment $record): string => $record->items
                        ->map(fn (OrderShipmentItem $i) => $i->quantity.' × '.($i->orderItem->oem_number_snapshot ?? '?'))
                        ->implode(', '))
                    ->wrap(),
                Tables\Columns\TextColumn::make('tracking_emailed_at')->label('Emailed')->dateTime('M j, Y H:i')->default('Not sent')->color('gray'),
            ])
            ->headerActions([
                Actions\CreateAction::make()
                    ->visible(fn (): bool => OrderResource::adminCan('edit orders'))
                    ->label('Add parcel')
                    ->modalHeading('Add a parcel')
                    ->modalDescription('Pick what is in this parcel. A part can be split over several parcels; the rest stays open to ship.')
                    ->schema(fn (Schema $schema): Schema => $schema->components([
                        Forms\Components\Select::make('carrier_id')->label('Carrier')
                            ->options(fn (): array => $this->carrierOptions())->searchable()->native(false)
                            ->default(fn (): ?int => $this->order()->carrier_id),
                        Forms\Components\TextInput::make('tracking_number')->label('Tracking number')->maxLength(100),
                        Forms\Components\DateTimePicker::make('shipped_at')->label('Shipped on')->default(now())->seconds(false),
                        Forms\Components\Textarea::make('note')->label('Note (internal)')->rows(2)->maxLength(500),
                        Forms\Components\Repeater::make('parcel_items')
                            ->label('Contents of this parcel')
                            ->columnSpanFull()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('Add another part')
                            ->schema([
                                Forms\Components\Select::make('order_item_id')->label('Part')
                                    ->options(fn (): array => $this->openLines())
                                    ->required()->native(false)->live()->columnSpan(2),
                                Forms\Components\TextInput::make('quantity')->label('Qty')
                                    ->numeric()->integer()->minValue(1)->required()->default(1)
                                    ->maxValue(fn (Get $get): int => $this->openQuantity(filled($get('order_item_id')) ? (int) $get('order_item_id') : null)),
                            ])->columns(3),
                        Forms\Components\Toggle::make('email_tracking')->label('Email the tracking details to the customer')->default(true),
                        Forms\Components\Toggle::make('mark_shipped')->label('Also set the order to "Shipped"')
                            ->helperText('Leave off for a partial shipment; switch on with the last parcel.')->default(false),
                    ])->columns(2))
                    ->using(function (array $data, Actions\CreateAction $action) {
                        $items = collect($data['parcel_items'] ?? [])
                            ->groupBy('order_item_id')
                            ->map(fn ($rows) => $rows->sum(fn ($r) => (int) $r['quantity']))
                            ->all();

                        try {
                            return app(OrderService::class)->createShipment(
                                $this->order(),
                                $data,
                                $items,
                                (bool) ($data['email_tracking'] ?? false),
                                (bool) ($data['mark_shipped'] ?? false),
                                auth('admin')->id(),
                            );
                        } catch (\InvalidArgumentException $e) {
                            Notification::make()->title('Parcel not saved')->body($e->getMessage())->danger()->send();
                            $action->halt();
                        }
                    }),
            ])
            ->recordActions([
                Actions\Action::make('sendTracking')
                    ->label('Send tracking email')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->visible(fn (OrderShipment $record): bool => OrderResource::adminCan('edit orders') && filled($record->tracking_number))
                    ->requiresConfirmation()
                    ->modalDescription('Email this parcel\'s carrier, tracking number and contents to the customer.')
                    ->action(function (OrderShipment $record): void {
                        app(OrderService::class)->emailShipment($record);
                        Notification::make()->title('Tracking email queued')->success()->send();
                    }),
                Actions\EditAction::make()->visible(fn (): bool => OrderResource::adminCan('edit orders')),
                Actions\DeleteAction::make()->visible(fn (): bool => OrderResource::adminCan('edit orders')),
            ])
            ->defaultSort('shipped_at', 'desc');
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
