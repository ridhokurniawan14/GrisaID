<?php

namespace App\Filament\Resources\StudentPhotos;

use App\Filament\Resources\StudentPhotos\Pages\ListStudentPhotos;
use App\Models\StudentPhoto;
use App\Support\StudentPhotoService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class StudentPhotoResource extends Resource
{
    protected static ?string $model = StudentPhoto::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCamera;
    protected static string|UnitEnum|null $navigationGroup = 'Data Master';
    protected static ?string $navigationLabel = 'Persetujuan Foto';
    protected static ?string $modelLabel = 'Foto siswa';
    protected static ?string $pluralModelLabel = 'Persetujuan Foto';
    protected static ?int $navigationSort = 90;

    public static function canAccess(): bool
    {
        return auth()->user()?->account_type === 'staff';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $n = StudentPhoto::where('status', 'pending')->count();
        } catch (\Throwable) {
            return null;
        }

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** Kelas siswa pada tahun ajaran aktif (kosong bila belum ada). */
    protected static function className(StudentPhoto $photo): string
    {
        try {
            $name = \Illuminate\Support\Facades\DB::table('student_enrollments as e')
                ->join('classrooms as c', 'c.id', '=', 'e.classroom_id')
                ->join('academic_years as y', 'y.id', '=', 'e.academic_year_id')
                ->where('e.student_id', $photo->student_id)->where('y.is_active', true)
                ->value('c.name');
        } catch (\Throwable) {
            $name = null;
        }

        return $name ?: 'Belum ada kelas';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('uploaded_at', 'desc')
            ->columns([
                ViewColumn::make('preview')->label('Foto')->view('filament.student-photo-preview')
                    ->action(
                        Action::make('lihatFoto')
                            ->modalHeading(fn (StudentPhoto $record) => $record->student?->full_name ?? 'Foto siswa')
                            ->modalContent(fn (StudentPhoto $record) => view('filament.student-photo-modal', ['record' => $record]))
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Tutup')
                            ->modalWidth('md')
                    ),
                TextColumn::make('student.full_name')->label('Siswa')->searchable()
                    ->description(fn (StudentPhoto $record) => 'NISN '.($record->student?->nisn ?? '-').' · '.self::className($record)),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'replaced' => 'Diganti'][$state] ?? $state)
                    ->color(fn ($state) => ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('uploaded_at')->label('Diunggah')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('rejected_reason')->label('Alasan')->placeholder('-')->limit(40),
            ])
            ->recordActions([
                Action::make('approve')->label('Setujui')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (StudentPhoto $r) => $r->status === 'pending')
                    ->requiresConfirmation()
                    ->action(function (StudentPhoto $r) {
                        app(StudentPhotoService::class)->approve($r, auth()->user());
                        Notification::make()->title('Foto disetujui')->success()->send();
                    }),
                Action::make('reject')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (StudentPhoto $r) => $r->status === 'pending')
                    ->schema([Textarea::make('reason')->label('Alasan (terlihat oleh siswa)')->required()->maxLength(200)])
                    ->action(function (StudentPhoto $r, array $data) {
                        app(StudentPhotoService::class)->reject($r, $data['reason'], auth()->user());
                        Notification::make()->title('Foto ditolak')->success()->send();
                    }),
                Action::make('reopen')->label('Buka kembali')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (StudentPhoto $record) => $record->status === 'rejected' && $record->path !== '' && StudentPhotoService::disk()->exists($record->path))
                    ->requiresConfirmation()
                    ->modalDescription('Penolakan dibatalkan dan foto kembali ke daftar Menunggu. Berkas foto ditolak hanya disimpan 7 hari.')
                    ->action(function (StudentPhoto $record) {
                        if (app(StudentPhotoService::class)->reopen($record)) {
                            Notification::make()->title('Foto dikembalikan ke Menunggu')->success()->send();
                        } else {
                            Notification::make()->title('Tidak bisa dibuka kembali')->body('Siswa sudah mengunggah foto baru atau berkas sudah dihapus.')->warning()->send();
                        }
                    }),
                Action::make('revoke')->label('Batalkan persetujuan')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (StudentPhoto $record) => $record->status === 'approved')
                    ->requiresConfirmation()
                    ->modalDescription('Foto kembali ke daftar Menunggu, lalu bisa disetujui atau ditolak ulang. Kartu pelajar siswa tidak tampil selama belum disetujui lagi.')
                    ->action(function (StudentPhoto $record) {
                        if (app(StudentPhotoService::class)->revoke($record)) {
                            Notification::make()->title('Persetujuan dibatalkan')->success()->send();
                        } else {
                            Notification::make()->title('Tidak bisa dibatalkan')->body('Siswa ini sudah mengunggah foto baru yang menunggu. Selesaikan yang itu dulu.')->warning()->send();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('approveMany')->label('Setujui terpilih')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->requiresConfirmation()->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $svc = app(StudentPhotoService::class);
                        $records->where('status', 'pending')->each(fn ($r) => $svc->approve($r, auth()->user()));
                        Notification::make()->title('Foto terpilih disetujui')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListStudentPhotos::route('/')];
    }
}
