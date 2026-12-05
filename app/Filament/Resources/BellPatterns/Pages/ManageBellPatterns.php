<?php

namespace App\Filament\Resources\BellPatterns\Pages;

use App\Filament\Resources\BellPatterns\BellPatternResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBellPatterns extends ManageRecords
{
    protected static string $resource = BellPatternResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('4xl')];
    }
}
