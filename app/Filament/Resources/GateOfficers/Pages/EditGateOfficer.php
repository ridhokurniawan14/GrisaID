<?php

namespace App\Filament\Resources\GateOfficers\Pages;

use App\Filament\Resources\GateOfficers\GateOfficerResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditGateOfficer extends EditRecord
{
    protected static string $resource = GateOfficerResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (filled($data['password'] ?? null)) {
            $data['must_change_password'] = true; // password direset admin → wajib ganti lagi
        }

        return $data;
    }
}
