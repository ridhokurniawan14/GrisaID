<?php

namespace App\Filament\Resources\DataCorrections;

use App\Filament\Resources\DataCorrections\Pages\ListDataCorrectionRequests;
use App\Models\DataCorrectionRequest;
use App\Support\DataCorrectionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DataCorrectionRequestResource extends Resource
{
    protected static ?string $model = DataCorrectionRequest::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;
    protected static string|UnitEnum|null $navigationGroup = 'Data Master';
    protected static ?string $navigationLabel = 'Perbaikan Data';
    protected static ?string $modelLabel = 'pengajuan perbaikan';
    protected static ?string $pluralModelLabel = 'Pengajuan Perbaikan Data';
    protected static ?int $navigationSort = 91;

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
            $n = DataCorrectionRequest::where('status', 'pending')->count();
        } catch (\Throwable) {
            return null;
        }

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('student.full_name')->label('Siswa')->searchable()
                    ->description(fn (DataCorrectionRequest $record) => 'NISN '.($record->student?->nisn ?? '-')),
                TextColumn::make('field')->label('Data')->formatStateUsing(fn (string $state) => DataCorrectionService::label($state)),
                TextColumn::make('current_value')->label('Sekarang')->placeholder('(kosong)')->wrap()->limit(60),
                TextColumn::make('proposed_value')->label('Menjadi')->wrap()->limit(60)->weight('bold'),
                TextColumn::make('note')->label('Catatan siswa')->placeholder('-')->limit(40)->toggleable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$state] ?? $state)
                    ->color(fn ($state) => ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('created_at')->label('Diajukan')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('reject_reason')->label('Alasan tolak')->placeholder('-')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('kk')->label('Lihat KK')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                    ->visible(fn (DataCorrectionRequest $record) => in_array($record->status, ['pending', 'rejected'], true) && filled($record->kk_path))
                    ->url(fn (DataCorrectionRequest $record) => route('staff.correction-kk', $record))->openUrlInNewTab(),
                Action::make('approve')->label('Setujui & terapkan')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (DataCorrectionRequest $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->modalDescription('Data siswa akan langsung diubah sesuai pengajuan. Pastikan sudah dicocokkan dengan KK. Berkas KK dihapus setelah diproses. Ingat: perbaiki juga di Dapodik agar tidak tertimpa saat impor berikutnya.')
                    ->action(function (DataCorrectionRequest $record) {
                        app(DataCorrectionService::class)->approve($record, auth()->user());
                        Notification::make()->title('Data diperbarui')->success()->send();
                    }),
                Action::make('reopen')->label('Buka kembali')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (DataCorrectionRequest $record) => $record->status === 'rejected' && filled($record->kk_path))
                    ->requiresConfirmation()
                    ->modalDescription('Penolakan dibatalkan dan pengajuan kembali ke daftar Menunggu. KK yang ditolak hanya disimpan 7 hari.')
                    ->action(function (DataCorrectionRequest $record) {
                        if (app(DataCorrectionService::class)->reopen($record)) {
                            Notification::make()->title('Pengajuan dikembalikan ke Menunggu')->success()->send();
                        } else {
                            Notification::make()->title('Tidak bisa dibuka kembali')->body('Berkas KK sudah dihapus atau ada pengajuan baru untuk data yang sama.')->warning()->send();
                        }
                    }),
                Action::make('revert')->label('Batalkan & kembalikan data')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (DataCorrectionRequest $record) => $record->status === 'approved')
                    ->requiresConfirmation()
                    ->modalDescription('Data siswa dikembalikan ke nilai sebelum diperbaiki. Pengajuan ditandai dibatalkan; siswa perlu mengajukan lagi bila masih perlu.')
                    ->action(function (DataCorrectionRequest $record) {
                        app(DataCorrectionService::class)->revert($record, auth()->user());
                        Notification::make()->title('Data dikembalikan')->success()->send();
                    }),
                Action::make('reject')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (DataCorrectionRequest $record) => $record->status === 'pending')
                    ->schema([Textarea::make('reason')->label('Alasan (terlihat oleh siswa)')->required()->maxLength(200)])
                    ->action(function (DataCorrectionRequest $record, array $data) {
                        app(DataCorrectionService::class)->reject($record, $data['reason'], auth()->user());
                        Notification::make()->title('Pengajuan ditolak')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListDataCorrectionRequests::route('/')];
    }
}
