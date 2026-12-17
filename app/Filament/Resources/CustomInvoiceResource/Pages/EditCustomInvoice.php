<?php

namespace App\Filament\Resources\CustomInvoiceResource\Pages;

use App\Filament\Resources\CustomInvoiceResource;
use App\Models\CustomInvoice;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditCustomInvoice extends EditRecord
{
    /** Full width: the form sits beside the live preview. */
    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected static string $resource = CustomInvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CustomInvoiceResource::makePreviewAction(),
            CustomInvoiceResource::makeDownloadAction(),
            CustomInvoiceResource::makeSendAction(),
            CustomInvoiceResource::makeAcceptAction(),
            CustomInvoiceResource::makeDeclineAction(),
            CustomInvoiceResource::makeMarkPaidAction(),
            ...CustomInvoiceResource::makeConvertActions(),
            CustomInvoiceResource::makeCreditNoteAction(),
            CustomInvoiceResource::makeDuplicateAction(),
            CustomInvoiceResource::makeCancelAction(),
        ];
    }

    public function getHeading(): string
    {
        /** @var CustomInvoice $record */
        $record = $this->getRecord();

        return 'Edit '.$record->invoice_number;
    }

    public function getSubheading(): ?string
    {
        return 'Only drafts can be edited. Totals are recalculated on save.';
    }

    protected function getRedirectUrl(): ?string
    {
        return CustomInvoiceResource::getUrl('index');
    }
}
