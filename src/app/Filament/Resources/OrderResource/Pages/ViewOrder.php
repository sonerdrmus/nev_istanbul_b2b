<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Support\StoreLocale;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('proformaPdf')
                ->label(__('store.order_confirmation.download_pdf'))
                ->icon('heroicon-o-document-arrow-down')
                ->url(fn (): string => $this->proformaUrl('store.proforma.pdf'))
                ->openUrlInNewTab(),
            Actions\Action::make('proformaExcel')
                ->label(__('store.order_confirmation.download_excel'))
                ->icon('heroicon-o-table-cells')
                ->url(fn (): string => $this->proformaUrl('store.proforma.excel'))
                ->openUrlInNewTab(),
            Actions\Action::make('orderFormPdf')
                ->label(__('store.order_confirmation.download_order_form'))
                ->icon('heroicon-o-clipboard-document-list')
                ->url(fn (): string => $this->proformaUrl('store.order-form.pdf'))
                ->openUrlInNewTab(),
        ];
    }

    private function proformaUrl(string $routeName): string
    {
        /** @var Order $order */
        $order = $this->record;
        $locale = StoreLocale::isSupported((string) ($order->locale ?? ''))
            ? (string) $order->locale
            : StoreLocale::default();

        return route($routeName, [
            'locale' => $locale,
            'order' => $order,
        ]);
    }
}
