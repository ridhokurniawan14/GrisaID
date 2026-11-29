<?php

namespace App\Filament\Resources\StudentCardTemplates\Pages;

use App\Filament\Resources\StudentCardTemplates\StudentCardTemplateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStudentCardTemplates extends ListRecords
{
    protected static string $resource = StudentCardTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
