<?php

namespace App\Filament\Resources\TeachingAssignments\Pages;

use App\Filament\Resources\TeachingAssignments\TeachingAssignmentResource;
use App\Models\ScheduleEntry;
use App\Models\Semester;
use App\Models\TeachingAssignment;
use App\Support\AssignmentImporter;
use App\Support\ScheduleTemplates;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\Facades\DB;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ManageTeachingAssignments extends ManageRecords
{
    protected static string $resource = TeachingAssignmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('fromSchedule')->label('Ambil dari Jadwal Pelajaran')->icon('heroicon-o-arrow-path')->color('gray')
                ->modalHeading('Isi beban mengajar dari jadwal yang sudah ada')
                ->modalDescription('Jumlah jam per minggu dihitung dari jadwal pelajaran semester berjalan (kelas + mapel + guru). Data beban yang sudah ada tidak diubah, kecuali kamu memilih menimpanya.')
                ->modalSubmitActionLabel('Ambil')
                ->schema([Toggle::make('overwrite')->label('Timpa jam beban yang sudah ada')->default(false)])
                ->action(function (array $data): void {
                    $sem = Semester::current();
                    if (! $sem) {
                        Notification::make()->danger()->title('Belum ada semester berjalan')->send();

                        return;
                    }

                    $rows = ScheduleEntry::query()->where('semester_id', $sem->id)->whereNotNull('subject_id')->whereNotNull('teacher_id')
                        ->select('classroom_id', 'subject_id', 'teacher_id', DB::raw('count(*) as jp'))
                        ->groupBy('classroom_id', 'subject_id', 'teacher_id')->get();

                    $best = [];
                    foreach ($rows as $r) {
                        $k = $r->classroom_id . '|' . $r->subject_id;
                        if (! isset($best[$k]) || $r->jp > $best[$k]->jp) {
                            $best[$k] = $r;
                        }
                    }

                    $created = $updated = $skipped = 0;
                    foreach ($best as $r) {
                        $ex = TeachingAssignment::query()->where(['semester_id' => $sem->id, 'classroom_id' => $r->classroom_id, 'subject_id' => $r->subject_id])->first();
                        if (! $ex) {
                            TeachingAssignment::query()->create(['semester_id' => $sem->id, 'classroom_id' => $r->classroom_id, 'subject_id' => $r->subject_id, 'teacher_id' => $r->teacher_id, 'hours' => min(255, (int) $r->jp)]);
                            $created++;
                        } elseif ($data['overwrite'] ?? false) {
                            $ex->update(['teacher_id' => $r->teacher_id, 'hours' => min(255, (int) $r->jp)]);
                            $updated++;
                        } else {
                            $skipped++;
                        }
                    }

                    Notification::make()->success()->title('Beban mengajar diambil dari jadwal')
                        ->body("{$created} baru, {$updated} diperbarui, {$skipped} dilewati (sudah ada).")->send();
                }),

            ActionGroup::make([
                Action::make('template')->label('Unduh template Excel')->icon('heroicon-o-arrow-down-tray')->action(fn() => ScheduleTemplates::assignments()),
                Action::make('import')->label('Impor dari Excel')->icon('heroicon-o-arrow-up-tray')
                    ->modalHeading('Impor beban mengajar')
                    ->modalDescription('Pakai template. Guru boleh ditulis dengan kode (mis. IN) atau nama. Petunjuk ada di lembar "Petunjuk".')
                    ->modalSubmitActionLabel('Proses')
                    ->schema([
                        FileUpload::make('file')->label('Berkas .xlsx')->required()->disk('local')->directory('tmp-imports')->visibility('private')
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(4096),
                        Toggle::make('auto_subject')->label('Buat mapel baru otomatis bila belum ada')->default(false),
                        Toggle::make('check_only')->label('Periksa saja, jangan simpan dulu')->default(true),
                    ])
                    ->action(function (array $data): void {
                        $sem = Semester::current();
                        if (! $sem) {
                            Notification::make()->danger()->title('Belum ada semester berjalan')->send();

                            return;
                        }

                        $check = (bool) ($data['check_only'] ?? true);

                        try {
                            $r = (new AssignmentImporter())->import(Storage::disk('local')->path($data['file']), $sem, (bool) ($data['auto_subject'] ?? false), $check);
                        } catch (Throwable $e) {
                            report($e);
                            Notification::make()->danger()->title('Berkas tidak bisa dibaca')->body('Pastikan berkas .xlsx dari template.')->send();

                            return;
                        } finally {
                            Storage::disk('local')->delete($data['file']);
                        }

                        $body = ($check ? 'Hasil pemeriksaan (belum disimpan): ' : 'Tersimpan: ') . "{$r['created']} baru, {$r['updated']} diperbarui."
                            . ($r['newSubjects'] ? "\nMapel baru: " . implode(', ', array_slice($r['newSubjects'], 0, 8)) . (count($r['newSubjects']) > 8 ? ' …' : '') : '')
                            . ($r['errors'] ? "\n\nKesalahan:\n" . implode("\n", array_slice($r['errors'], 0, 12)) . (count($r['errors']) > 12 ? "\n… dan " . (count($r['errors']) - 12) . ' lainnya' : '') : '');

                        Notification::make()->title($r['errors'] ? 'Selesai dengan catatan' : ($check ? 'Berkas siap diimpor' : 'Impor selesai'))
                            ->body($body)->color($r['errors'] ? 'warning' : 'success')->persistent()->send();
                    }),
            ])->label('Excel')->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),

            CreateAction::make()->mutateDataUsing(fn(array $data): array => $data + ['semester_id' => Semester::current()?->id]),
        ];
    }
}
