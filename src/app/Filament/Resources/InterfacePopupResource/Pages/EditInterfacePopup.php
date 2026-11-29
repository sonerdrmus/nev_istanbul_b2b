<?php

namespace App\Filament\Resources\InterfacePopupResource\Pages;

use App\Filament\Resources\InterfacePopupResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditInterfacePopup extends EditRecord
{
    protected static string $resource = InterfacePopupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
