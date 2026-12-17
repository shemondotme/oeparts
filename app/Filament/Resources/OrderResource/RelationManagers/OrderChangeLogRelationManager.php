<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Filament\Support\AdminUi;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Who changed what on this order, and when: every edit of an order field is written to the activity log with the
 * old and the new value (see Order::booted()); status changes are in the status history tab with their reason.
 */
class OrderChangeLogRelationManager extends RelationManager
{
    protected static string $relationship = 'activityLogs';

    protected static ?string $title = 'Change log';

    protected static bool $isReadOnly = true;

    public function table(Table $table): Table
    {
        return AdminUi::configureTable($table)
            ->recordTitleAttribute('action')
            ->modifyQueryUsing(fn ($query) => $query->with('admin')->where('action', 'order_updated'))
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('When')
                    ->dateTime('M j, Y H:i:s')
                    ->sortable(),
                Tables\Columns\TextColumn::make('admin.name')
                    ->label('By')
                    ->getStateUsing(fn ($record): string => $record->admin?->name ?? 'System'),
                Tables\Columns\TextColumn::make('changes')
                    ->label('Changed')
                    ->getStateUsing(function ($record): string {
                        $old = (array) $record->old_values;
                        $new = (array) $record->new_values;

                        return collect($new)->map(fn ($value, $field): string => Str::headline((string) $field).': '
                            .self::show($old[$field] ?? null).' → '.self::show($value))->implode("\n");
                    })
                    ->wrap()
                    ->extraAttributes(['style' => 'white-space: pre-line']),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25]);
    }

    private static function show(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return Str::limit(is_scalar($value) ? (string) $value : json_encode($value), 60);
    }
}
