<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Enums\PaymentGateway;
use App\Enums\PaymentTransactionStatus;
use App\Filament\Resources\OrderResource;
use App\Filament\Support\AdminUi;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class PaymentRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $recordTitleAttribute = 'transaction_id';

    protected static bool $isReadOnly = false;

    /** There is no separate 'create payments' permission: whoever may edit payments may record one. */
    protected function getCreateAuthorizationResponse(): \Illuminate\Auth\Access\Response
    {
        return OrderResource::adminCan('edit payments') ? \Illuminate\Auth\Access\Response::allow() : \Illuminate\Auth\Access\Response::deny();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\Select::make('gateway')
                ->label('Gateway')
                ->options([
                    PaymentGateway::BankTransfer->value => 'Bank transfer / manual',
                    PaymentGateway::Paysera->value => 'Paysera',
                    PaymentGateway::Airwallex->value => 'Airwallex',
                ])
                ->default(PaymentGateway::BankTransfer->value)
                ->required()
                ->native(false),
            Forms\Components\Select::make('status')
                ->label('Status')
                ->options([
                    PaymentTransactionStatus::Pending->value => 'Pending',
                    PaymentTransactionStatus::Authorized->value => 'Authorized (held)',
                    PaymentTransactionStatus::Captured->value => 'Captured (money received)',
                    PaymentTransactionStatus::Failed->value => 'Failed',
                    PaymentTransactionStatus::Refunded->value => 'Refunded',
                ])
                ->default(PaymentTransactionStatus::Captured->value)
                ->required()
                ->native(false),
            Forms\Components\TextInput::make('amount')
                ->label('Amount')
                ->numeric()->minValue(0)->step(0.01)->prefix('€')
                ->required()
                ->helperText('A part payment is fine: record each amount received on its own line.'),
            Forms\Components\TextInput::make('transaction_id')
                ->label('Transaction / bank reference')
                ->maxLength(200),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return AdminUi::configureTable($table)->recordTitleAttribute('transaction_id')
            ->columns([
                Tables\Columns\TextColumn::make('gateway')
                    ->label('Gateway')
                    ->badge()
                    ->formatStateUsing(fn (PaymentGateway $state): string => match ($state) {
                        PaymentGateway::Airwallex => 'Airwallex',
                        PaymentGateway::Paysera => 'Paysera',
                        PaymentGateway::BankTransfer => 'Bank Transfer',
                    })
                    ->color(fn (PaymentGateway $state): string => match ($state) {
                        PaymentGateway::Airwallex => 'info',
                        PaymentGateway::Paysera => 'success',
                        PaymentGateway::BankTransfer => 'warning',
                    })
                    ->icon(fn (PaymentGateway $state): string => match ($state) {
                        PaymentGateway::Airwallex => 'heroicon-o-globe-alt',
                        PaymentGateway::Paysera => 'heroicon-o-credit-card',
                        PaymentGateway::BankTransfer => 'heroicon-o-building-library',
                    }),
                Tables\Columns\TextColumn::make('transaction_id')
                    ->label('Transaction ID')
                    ->searchable()
                    ->copyable()
                    ->fontMono()
                    ->limit(30)
                    ->default('—'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (PaymentTransactionStatus $state): string => match ($state) {
                        PaymentTransactionStatus::Pending => 'Pending',
                        PaymentTransactionStatus::Authorized => 'Authorized',
                        PaymentTransactionStatus::Captured => 'Captured',
                        PaymentTransactionStatus::Failed => 'Failed',
                        PaymentTransactionStatus::Refunded => 'Refunded',
                    })
                    ->color(fn (PaymentTransactionStatus $state): string => AdminUi::paymentStatusColor($state)),
                Tables\Columns\TextColumn::make('amount')
                    ->label('Amount')
                    ->getStateUsing(fn ($record): string => format_money($record->amount))
                    ->alignEnd()
                    ->fontMono()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('M j, Y H:i')
                    ->sortable(),
            ])
            ->headerActions([
                Actions\CreateAction::make()->label('Record a payment')->modalHeading('Record a payment')
                    ->visible(fn (): bool => OrderResource::adminCan('edit payments')),
            ])
            ->recordActions([
                Actions\EditAction::make()
                    ->visible(fn (): bool => OrderResource::adminCan('edit payments'))
                    ->modalDescription('Correcting a payment that came through a gateway only changes this record, not the money at the gateway.'),
                Actions\DeleteAction::make()
                    ->visible(fn (): bool => OrderResource::adminCan('delete payments')),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
