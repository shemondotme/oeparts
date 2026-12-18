<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Enums\RefundStatus;
use App\Filament\Resources\OrderResource;
use App\Filament\Support\AdminUi;
use App\Models\Order;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;

class RefundRequestRelationManager extends RelationManager
{
    protected static string $relationship = 'refundRequests';

    protected static ?string $recordTitleAttribute = 'reason';

    protected static bool $isReadOnly = false;

    /** Refunds added by staff on behalf of the customer need 'process refunds' (the resource itself has no create page). */
    protected function getCreateAuthorizationResponse(): Response
    {
        return OrderResource::adminCan('process refunds') ? Response::allow() : Response::deny();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\TextInput::make('amount_requested')
                ->label('Refund amount')
                ->numeric()->minValue(0.01)->step(0.01)->prefix('€')
                ->required()
                ->helperText('A part refund is fine — type the amount to give back.'),
            Forms\Components\Select::make('status')
                ->label('Status')
                ->options(collect(RefundStatus::cases())->mapWithKeys(fn (RefundStatus $s): array => [$s->value => ucfirst($s->value)])->all())
                ->default(RefundStatus::Approved->value)
                ->required()
                ->native(false)
                ->helperText('The customer\'s refund email is sent from Commerce → Refund Requests ("Mark as processed"), not from here.'),
            Forms\Components\Textarea::make('reason')
                ->label('Reason')
                ->required()
                ->rows(2)
                ->columnSpanFull(),
            Forms\Components\Textarea::make('admin_note')
                ->label('Internal note')
                ->rows(2)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return AdminUi::configureTable($table)->recordTitleAttribute('reason')
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Customer')
                    ->searchable(),
                Tables\Columns\TextColumn::make('amount_requested')
                    ->label('Amount Requested')
                    ->getStateUsing(fn ($record): string => format_money($record->amount_requested))
                    ->fontMono()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => match ($state) {
                        RefundStatus::Pending => 'Pending',
                        RefundStatus::Approved => 'Approved',
                        RefundStatus::Rejected => 'Rejected',
                        RefundStatus::Processed => 'Processed',
                        default => $state->value ?? (string) $state,
                    })
                    ->color(fn ($state): string => match ($state) {
                        RefundStatus::Pending => 'warning',
                        RefundStatus::Approved => 'success',
                        RefundStatus::Rejected => 'danger',
                        RefundStatus::Processed => 'info',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Requested')
                    ->dateTime('M j, Y H:i')
                    ->sortable(),
            ])
            ->headerActions([
                Actions\CreateAction::make()
                    ->visible(fn (): bool => OrderResource::adminCan('process refunds'))
                    ->label('Add a refund')
                    ->modalHeading('Add a refund for this order')
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['user_id'] = $this->order()->user_id;

                        return $data;
                    }),
            ])
            ->recordActions([
                Actions\EditAction::make()
                    ->visible(fn (): bool => OrderResource::adminCan('process refunds')),
                Actions\DeleteAction::make()
                    ->visible(fn (): bool => OrderResource::adminCan('process refunds')),
            ])
            ->defaultSort('created_at', 'desc');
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
