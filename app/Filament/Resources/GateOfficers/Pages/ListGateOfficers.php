<?php

namespace App\Filament\Resources\GateOfficers\Pages;

use App\Filament\Resources\GateOfficers\GateOfficerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListGateOfficers extends ListRecords
{
    protected static string $resource = GateOfficerResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
