<?php

namespace App\Filament\Resources\DisciplineTypes\Pages;

use App\Filament\Resources\DisciplineTypes\DisciplineTypeResource;
use App\Models\DisciplineType;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDisciplineTypes extends ManageRecords
{
    protected static string $resource = DisciplineTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(fn (array $data): array => $data + ['sort' => (int) DisciplineType::query()->max('sort') + 1]),
        ];
    }
}
