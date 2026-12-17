<?php

namespace App\Filament\Resources\PaymentLinkResource\Pages;

use App\Filament\Resources\PaymentLinkResource;
use App\Filament\Support\AdminUi;
use App\Filament\Pages\Settings\StoreOperationsSettings;
use App\Models\PaymentLink;
use App\Services\Payments\PaymentLinkService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPaymentLinks extends ListRecords
{
    protected static string $resource = PaymentLinkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('createLink')
                ->label('New payment link')
                ->icon('heroicon-o-plus')
                ->authorize('create')
                ->modalHeading('New payment link')
                ->modalDescription('For an amount that belongs to no order or invoice, such as a deposit. For an order or an invoice, use its own page instead.')
                ->modalSubmitActionLabel('Create link')
                ->schema(PaymentLinkResource::formComponents())
                ->action(function (array $data): void {
                    try {
                        $service = app(PaymentLinkService::class);
                        $link = $service->issueStandalone(
                            (string) $data['amount'],
                            (string) $data['currency'],
                            $data['description'] ?? null,
                            $data['payer_email'] ?? null,
                            (string) ($data['locale'] ?? 'en'),
                            auth('admin')->id(),
                        );
                    } catch (\Throwable $e) {
                        Notification::make()->title('Payment link not created')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    $url = $service->url($link);

                    $this->js('window.navigator.clipboard.writeText('.\Illuminate\Support\Js::from($url).')');

                    Notification::make()
                        ->title('Payment link created and copied')
                        ->body($url)
                        ->success()
                        ->persistent()
                        ->send();
                }),
            AdminUi::settingsLinkAction(StoreOperationsSettings::class),
        ];
    }
}
