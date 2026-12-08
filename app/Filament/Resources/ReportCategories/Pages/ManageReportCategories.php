<?php

namespace App\Filament\Resources\ReportCategories\Pages;

use App\Filament\Resources\ReportCategories\ReportCategoryResource;
use App\Models\ReportCategory;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageReportCategories extends ManageRecords
{
    protected static string $resource = ReportCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(fn (array $data): array => $data + ['sort' => (int) ReportCategory::query()->max('sort') + 1]),
        ];
    }
}
