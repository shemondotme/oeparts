<?php

namespace App\Filament\Resources;

use App\Enums\PaymentLinkStatus;
use App\Filament\Resources\PaymentLinkResource\Pages;
use App\Filament\Support\AdminUi;
use App\Models\CustomInvoice;
use App\Models\Order;
use App\Models\PaymentLink;
use App\Services\Payments\PaymentLinkService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Js;
use Livewire\Component;

/**
 * Every payment link ever issued — for an order, a custom invoice, or a free amount — with what it asked for and
 * whether it was paid. Links for orders and invoices are normally created where those live (the order page, the
 * invoice email); this is where a stand-alone one (a deposit, a one-off charge) is made, and where any link can be
 * copied, re-sent or cancelled.
 */
class PaymentLinkResource extends Resource
{
    protected static ?string $model = PaymentLink::class;

    protected static ?string $slug = 'payment-links';

    protected static ?string $modelLabel = 'payment link';

    protected static ?string $pluralModelLabel = 'payment links';

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-link';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Commerce';
    }

    public static function getNavigationSort(): ?int
    {
        return 51;
    }

    public static function getRecordTitleAttribute(): ?string
    {
        return 'ref';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents())->columns(2);
    }

    /** The fields of the "New payment link" form (used by the modal on the list page). */
    public static function formComponents(): array
    {
        return [
            Forms\Components\TextInput::make('amount')
                ->label('Amount')
                ->numeric()->minValue(0.01)->required()
                ->default(null),
            Forms\Components\Select::make('currency')
                ->options(['EUR' => 'EUR', 'USD' => 'USD', 'GBP' => 'GBP', 'PLN' => 'PLN'])
                ->default(fn (): string => strtoupper((string) settings('general.currency', 'EUR')))
                ->native(false)->required(),
            Forms\Components\TextInput::make('description')
                ->label('What is it for?')
                ->maxLength(255)
                ->placeholder('e.g. Deposit for part A2024101247')
                ->helperText('Shown to the customer on the payment page and in the email.')
                ->columnSpanFull(),
            Forms\Components\TextInput::make('payer_email')
                ->label('Customer email (optional)')
                ->email()
                ->helperText('If filled, "Send by email" is offered right after the link is created.'),
            Forms\Components\Select::make('locale')
                ->label('Language')
                ->options(['en' => 'English', 'de' => 'Deutsch', 'es' => 'Español', 'fr' => 'Français', 'lt' => 'Lietuvių'])
                ->default('en')->native(false)->required(),
        ];
    }

    public static function table(Table $table): Table
    {
        return AdminUi::configureTable($table)
            ->recordUrl(null) // a link has no page of its own: its row actions are all there is
            ->columns([
                Tables\Columns\TextColumn::make('ref')
                    ->label('Link')
                    ->searchable()
                    ->fontFamily('mono'),
                Tables\Columns\TextColumn::make('for')
                    ->label('For')
                    ->state(fn (PaymentLink $record): string => $record->description ?: '—')
                    ->url(fn (PaymentLink $record): ?string => self::payableUrl($record))
                    ->color(fn (PaymentLink $record): ?string => self::payableUrl($record) ? 'primary' : null)
                    ->limit(40),
                Tables\Columns\TextColumn::make('payable_type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        PaymentLink::PAYABLE_ORDER => 'Order',
                        PaymentLink::PAYABLE_INVOICE => 'Invoice',
                        default => 'Stand-alone',
                    })
                    ->color('gray'),
                Tables\Columns\TextColumn::make('amount')
                    ->formatStateUsing(fn ($state, PaymentLink $record): string => format_price($state, $record->currency))
                    ->sortable()
                    ->fontFamily('mono')
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->state(fn (PaymentLink $record): PaymentLinkStatus => $record->status === PaymentLinkStatus::Active && $record->isExpired() ? PaymentLinkStatus::Expired : $record->status)
                    ->formatStateUsing(fn (PaymentLinkStatus $state): string => $state->getLabel())
                    ->color(fn (PaymentLinkStatus $state): string => $state->getColor()),
                Tables\Columns\TextColumn::make('sent_count')
                    ->label('Sent')
                    ->alignCenter()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('expires_at')
                    ->label('Valid until')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->fontFamily('mono'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(PaymentLinkStatus::class)->native(false),
                Tables\Filters\SelectFilter::make('payable_type')
                    ->label('Type')
                    ->options([PaymentLink::PAYABLE_ORDER => 'Order', PaymentLink::PAYABLE_INVOICE => 'Invoice'])
                    ->native(false),
            ])
            ->actions([
                Actions\ActionGroup::make([
                    static::makeCopyAction(),
                    static::makeSendAction(),
                    static::makeCancelAction(),
                ]),
            ])
            ->emptyStateIcon('heroicon-o-link')
            ->emptyStateHeading('No payment links yet')
            ->emptyStateDescription('Links for orders and invoices appear here once they are created. Use "New payment link" for a deposit or a one-off amount.');
    }

    /** Where the admin goes to see what the link is for. */
    private static function payableUrl(PaymentLink $link): ?string
    {
        return match ($link->payable_type) {
            PaymentLink::PAYABLE_ORDER => Order::whereKey($link->payable_id)->exists() ? OrderResource::getUrl('view', ['record' => $link->payable_id]) : null,
            PaymentLink::PAYABLE_INVOICE => CustomInvoice::whereKey($link->payable_id)->exists() ? CustomInvoiceResource::getUrl('view', ['record' => $link->payable_id]) : null,
            default => null,
        };
    }

    public static function makeCopyAction(): Actions\Action
    {
        return Actions\Action::make('copy')
            ->label('Copy link')
            ->icon('heroicon-o-clipboard-document')
            ->authorize('view')
            ->action(function (PaymentLink $record, Component $livewire): void {
                $url = app(PaymentLinkService::class)->url($record);

                $livewire->js('window.navigator.clipboard.writeText('.Js::from($url).')');

                Notification::make()->title('Payment link copied')->body($url)->success()->send();
            });
    }

    public static function makeSendAction(): Actions\Action
    {
        return Actions\Action::make('send')
            ->label('Send by email')
            ->icon('heroicon-o-paper-airplane')
            ->authorize('update')
            ->visible(fn (PaymentLink $record): bool => $record->isUsable())
            ->modalHeading('Email this payment link')
            ->modalSubmitActionLabel('Send')
            ->schema([
                Forms\Components\TextInput::make('email')
                    ->label('Send to')->email()->required()
                    ->default(fn (PaymentLink $record): ?string => $record->payer_email),
                Forms\Components\Textarea::make('message')
                    ->label('Personal note (optional)')->rows(3)->maxLength(1000),
            ])
            ->action(function (PaymentLink $record, array $data): void {
                try {
                    app(PaymentLinkService::class)->email($record, $data['email'], $data['message'] ?? null);
                } catch (\Throwable $e) {
                    Notification::make()->title('Payment link not sent')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Payment link sent')->body("Emailed to {$data['email']}.")->success()->send();
            });
    }

    public static function makeCancelAction(): Actions\Action
    {
        return Actions\Action::make('cancel')
            ->label('Cancel link')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->authorize('update')
            ->visible(fn (PaymentLink $record): bool => $record->status === PaymentLinkStatus::Active)
            ->requiresConfirmation()
            ->modalHeading('Cancel this payment link')
            ->modalDescription('The customer can no longer pay through it. A payment already started on the payment page is still credited if it completes.')
            ->action(function (PaymentLink $record): void {
                app(PaymentLinkService::class)->cancel($record);

                Notification::make()->title('Payment link cancelled')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPaymentLinks::route('/'),
        ];
    }
}
