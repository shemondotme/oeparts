<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Enums\OrderStatus;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\RelationManagers\OrderChangeLogRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\OrderItemsRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\OrderNotesRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\OrderStatusHistoryRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\PaymentRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\RefundRequestRelationManager;
use App\Models\Order;
use App\Services\OrderService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    public function getHeading(): string
    {
        return "Edit Order #{$this->getRecord()->order_number}";
    }

    public function getSubheading(): ?string
    {
        $record = $this->getRecord();
        $updated = $record->updated_at?->diffForHumans() ?? 'recently';
        $created = $record->created_at?->format('d M Y H:i') ?? '—';

        $deleted = $record->trashed() ? ' | DELETED '.$record->deleted_at?->format('d M Y H:i') : '';

        return "Placed {$created} | Last updated {$updated}{$deleted}";
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return OrderResource::normalizeBilling($data);
    }

    /**
     * The status is changed through OrderService::overrideStatus() so that every change — also a step back — is
     * written to the status history and runs the same follow-ups (stock, card hold, refund queue) as any other
     * status change. Everything else is saved as typed, and the change log records who changed what.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Order $record */
        $newStatus = $data['status'] ?? null;
        unset($data['status']);

        $record->update($data);

        if ($newStatus !== null) {
            $new = $newStatus instanceof OrderStatus ? $newStatus : OrderStatus::from((string) $newStatus);

            if ($new !== $record->status) {
                app(OrderService::class)->overrideStatus($record, $new, 'Changed on the edit form', auth('admin')->id(), notifyCustomer: false, runSideEffects: true);
            }
        }

        return $record;
    }

    /** The Items tab recalculated the totals: show the new figures without dropping other unsaved edits. */
    #[On('refreshOrderForm')]
    public function refreshOrderForm(): void
    {
        $fresh = $this->getRecord()->refresh();

        foreach (['subtotal', 'discount_amount', 'shipping_cost', 'vat_amount', 'grand_total'] as $field) {
            $this->data[$field] = (string) $fresh->{$field};
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            OrderResource::makeChangeStatusAction(),
            Actions\Action::make('recalculateTotals')
                ->label('Recalculate totals')
                ->icon('heroicon-o-calculator')
                ->color('gray')
                ->tooltip('Fill subtotal, discount, shipping, VAT and total from the items, destination, shipping method and coupon shown in the form. Nothing is saved until you press Save changes.')
                ->action(function (): void {
                    $data = $this->data;
                    $r = app(OrderService::class)->calculateFull(
                        $this->getRecord(),
                        $data['shipping_country_code'] ?? null,
                        filled($data['shipping_method_id'] ?? null) ? (int) $data['shipping_method_id'] : null,
                        filled($data['coupon_id'] ?? null) ? (int) $data['coupon_id'] : null,
                        (bool) ($data['vat_exempt'] ?? false),
                        (string) ($data['urgent_processing_fee'] ?? '0'),
                        (string) ($data['handling_fee'] ?? '0'),
                    );

                    foreach (['subtotal', 'discount_amount', 'shipping_cost', 'vat_amount', 'grand_total'] as $field) {
                        $this->data[$field] = $r[$field];
                    }

                    $note = 'VAT '.rtrim(rtrim($r['vat_rate'], '0'), '.').'% — '.$r['vat_reason'].'. Review the figures and press Save changes.';
                    if ($r['warnings'] !== []) {
                        $note .= ' Warning: '.implode(' ', $r['warnings']);
                    }

                    Notification::make()->title('Totals recalculated')->body($note)->color($r['warnings'] === [] ? 'success' : 'warning')->send();
                }),
            Actions\ViewAction::make()
                ->label('View Order')
                ->color('gray'),
            Actions\RestoreAction::make(),
            Actions\ActionGroup::make([
                Actions\DeleteAction::make()
                    ->modalHeading('Delete Order')
                    ->modalDescription('The order is hidden from the lists but kept; you can bring it back from the "Deleted orders" filter. Prefer cancelling via "Change Status" for real orders.')
                    ->modalSubmitActionLabel('Yes, delete'),
            ])
                ->icon('heroicon-o-ellipsis-vertical')
                ->color('gray'),
        ];
    }

    /**
     * Everything that belongs to the order can be changed from here: the items (with parts from the catalogue), the
     * payments and refunds, the notes — and the status history and change log show who did what.
     */
    public function getRelationManagers(): array
    {
        return [
            OrderItemsRelationManager::class,
            PaymentRelationManager::class,
            RefundRequestRelationManager::class,
            OrderNotesRelationManager::class,
            OrderStatusHistoryRelationManager::class,
            OrderChangeLogRelationManager::class,
        ];
    }
}
