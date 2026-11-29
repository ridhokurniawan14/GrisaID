<?php

namespace App\Filament\Resources\DataCorrections\Pages;

use App\Filament\Resources\DataCorrections\DataCorrectionRequestResource;
use App\Models\DataCorrectionRequest;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListDataCorrectionRequests extends ListRecords
{
    protected static string $resource = DataCorrectionRequestResource::class;

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('Menunggu')->badge(DataCorrectionRequest::where('status', 'pending')->count() ?: null)->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')),
            'approved' => Tab::make('Disetujui')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'approved')),
            'rejected' => Tab::make('Ditolak')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'rejected')),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'pending';
    }
}
