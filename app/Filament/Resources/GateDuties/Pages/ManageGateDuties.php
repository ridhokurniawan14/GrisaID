<?php

namespace App\Filament\Resources\GateDuties\Pages;

use App\Filament\Resources\GateDuties\GateDutyResource;
use App\Models\GateDuty;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;

class ManageGateDuties extends ManageRecords
{
    protected static string $resource = GateDutyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah penugasan')->createAnother(false)
                ->using(function (array $data): Model {
                    $last = null;
                    $ids = array_unique((array) ($data['user_ids'] ?? []));

                    foreach ($ids as $uid) {
                        $last = GateDuty::query()->create([
                            'user_id' => $uid, 'from_date' => $data['from_date'], 'to_date' => $data['to_date'],
                            'days' => ($data['days'] ?? []) ?: null, 'note' => $data['note'] ?? null,
                        ]);
                    }

                    Notification::make()->success()->title(count($ids).' petugas piket ditugaskan')->send();

                    return $last ?? new GateDuty();
                }),
        ];
    }
}
