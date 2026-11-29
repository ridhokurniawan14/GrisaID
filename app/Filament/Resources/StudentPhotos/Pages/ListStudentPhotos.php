<?php

namespace App\Filament\Resources\StudentPhotos\Pages;

use App\Filament\Resources\StudentPhotos\StudentPhotoResource;
use App\Models\StudentPhoto;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListStudentPhotos extends ListRecords
{
    protected static string $resource = StudentPhotoResource::class;

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('Menunggu')->badge(StudentPhoto::where('status', 'pending')->count() ?: null)->badgeColor('warning')
                ->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'pending')),
            'approved' => Tab::make('Disetujui')->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'approved')),
            'rejected' => Tab::make('Ditolak')->modifyQueryUsing(fn(Builder $query) => $query->where('status', 'rejected')),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'pending';
    }
}
