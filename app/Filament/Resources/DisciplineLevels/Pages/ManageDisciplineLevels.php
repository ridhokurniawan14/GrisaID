<?php

namespace App\Filament\Resources\DisciplineLevels\Pages;

use App\Filament\Resources\DisciplineLevels\DisciplineLevelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDisciplineLevels extends ManageRecords
{
    protected static string $resource = DisciplineLevelResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
