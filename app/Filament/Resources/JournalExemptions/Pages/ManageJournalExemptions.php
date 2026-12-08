<?php

namespace App\Filament\Resources\JournalExemptions\Pages;

use App\Filament\Resources\JournalExemptions\JournalExemptionResource;
use App\Models\Classroom;
use App\Models\JournalExemption;
use App\Models\Semester;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;

class ManageJournalExemptions extends ManageRecords
{
    protected static string $resource = JournalExemptionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah pengecualian')->createAnother(false)
                ->using(function (array $data): Model {
                    $sem = Semester::current();
                    $ids = collect($data['classroom_ids'] ?? []);

                    if ($data['all_xii'] ?? false) {
                        $ids = $ids->merge(Classroom::query()->where('academic_year_id', $sem?->academic_year_id)->where('name', 'ilike', 'XII%')->pluck('id'));
                    }

                    $last = null;
                    foreach ($ids->unique() as $cid) {
                        $last = JournalExemption::query()->updateOrCreate(
                            ['semester_id' => $sem?->id, 'classroom_id' => $cid, 'from_date' => $data['from_date'] ?? null, 'to_date' => $data['to_date'] ?? null],
                            ['reason' => $data['reason']],
                        );
                    }

                    Notification::make()->success()->title($ids->unique()->count().' kelas dikecualikan dari kewajiban jurnal')->send();

                    return $last ?? new JournalExemption();
                }),
        ];
    }
}
