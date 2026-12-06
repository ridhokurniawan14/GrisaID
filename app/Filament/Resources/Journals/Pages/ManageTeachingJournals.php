<?php

namespace App\Filament\Resources\Journals\Pages;

use App\Filament\Resources\Journals\TeachingJournalResource;
use App\Models\Teacher;
use App\Support\JournalPdf;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageTeachingJournals extends ManageRecords
{
    protected static string $resource = TeachingJournalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')->label('Cetak PDF jurnal guru')->icon('heroicon-o-printer')
                ->modalHeading('Cetak jurnal mengajar (PDF)')->modalSubmitActionLabel('Unduh')
                ->fillForm(fn (): array => ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()])
                ->schema([
                    Select::make('teacher_id')->label('Guru')->required()->searchable()
                        ->options(fn (): array => Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(fn (Teacher $t) => [$t->id => $t->full_name])->all()),
                    DatePicker::make('from')->label('Dari tanggal')->required(),
                    DatePicker::make('to')->label('Sampai tanggal')->required()->afterOrEqual('from'),
                    TextInput::make('principal')->label('Nama kepala sekolah (tanda tangan)')->maxLength(120),
                    TextInput::make('principal_nip')->label('NIP kepala sekolah (opsional)')->maxLength(60),
                    TextInput::make('teacher_nip')->label('NIP guru (opsional)')->maxLength(60),
                ])
                ->action(function (array $data) {
                    $binary = JournalPdf::make((string) $data['teacher_id'], (string) $data['from'], (string) $data['to'], (string) ($data['principal'] ?? ''), (string) ($data['principal_nip'] ?? ''), (string) ($data['teacher_nip'] ?? ''));

                    if ($binary === null) {
                        Notification::make()->warning()->title('Tidak ada jurnal pada rentang itu')->send();

                        return null;
                    }

                    return response()->streamDownload(fn () => print($binary), 'jurnal-guru-'.$data['from'].'_'.$data['to'].'.pdf', ['Content-Type' => 'application/pdf']);
                }),
        ];
    }
}
