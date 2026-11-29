<?php

namespace App\Filament\Resources\GateAttendances;

use App\Filament\Resources\GateAttendances\Pages\ListGateAttendances;
use App\Models\GateAttendance;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class GateAttendanceResource extends Resource
{
    protected static ?string $model = GateAttendance::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;
    protected static string|UnitEnum|null $navigationGroup = 'Kehadiran';
    protected static ?string $navigationLabel = 'Absensi Gerbang';
    protected static ?string $modelLabel = 'absensi gerbang';
    protected static ?string $pluralModelLabel = 'Absensi Gerbang';
    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return auth()->user()?->account_type === 'staff';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    private static function className(GateAttendance $record): string
    {
        try {
            return (string) (DB::table('student_enrollments as e')
                ->join('classrooms as c', 'c.id', '=', 'e.classroom_id')
                ->join('academic_years as y', 'y.id', '=', 'e.academic_year_id')
                ->where('e.student_id', $record->student_id)->where('y.is_active', true)->value('c.name') ?? '-');
        } catch (\Throwable) {
            return '-';
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('scanned_at', 'desc')
            ->columns([
                TextColumn::make('student.full_name')->label('Siswa')->searchable()
                    ->description(fn(GateAttendance $record) => 'NISN ' . ($record->student?->nisn ?? '-') . ' · ' . self::className($record)),
                TextColumn::make('date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('scanned_at')->label('Jam masuk')->dateTime('H:i')->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn($state) => ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'sakit' => 'Sakit', 'izin' => 'Izin', 'alpa' => 'Alpa'][$state] ?? $state)
                    ->color(fn($state) => match ($state) {
                        'hadir' => 'success',
                        'terlambat' => 'warning',
                        'sakit' => 'info',
                        'izin' => 'primary',
                        default => 'danger'
                    }),
                TextColumn::make('method')->label('Cara')->badge()->color('gray')
                    ->formatStateUsing(fn($state) => ['qr' => 'QR', 'manual' => 'Manual', 'wali' => 'Wali kelas'][$state] ?? $state),
            ])
            ->filters([
                Filter::make('tanggal')
                    ->schema([DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())])
                    ->query(fn(Builder $query, array $data): Builder => $query->when($data['tanggal'] ?? null, fn($q, $d) => $q->whereDate('date', $d))),
                SelectFilter::make('status')->options(['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'sakit' => 'Sakit', 'izin' => 'Izin']),
                Filter::make('kelas')
                    ->schema([Select::make('kelas')->label('Kelas')->searchable()->options(fn() => DB::table('classrooms as c')->join('academic_years as y', 'y.id', '=', 'c.academic_year_id')
                        ->where('y.is_active', true)->orderBy('c.name')->pluck('c.name', 'c.id')->all())])
                    ->query(fn(Builder $query, array $data): Builder => $query->when($data['kelas'] ?? null, fn($q, $kelas) => $q->whereIn(
                        'student_id',
                        DB::table('student_enrollments as e')->join('academic_years as y', 'y.id', '=', 'e.academic_year_id')
                            ->where('y.is_active', true)->where('e.classroom_id', $kelas)->select('e.student_id')
                    ))),
            ])
            ->recordActions([DeleteAction::make()->label('Hapus')->modalDescription('Hapus catatan masuk ini (misal salah scan). Siswa bisa scan ulang.')])
            // Centang beberapa (atau "pilih semua") lalu hapus sekaligus bila ada yang keliru.
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Hapus terpilih')
                        ->modalHeading('Hapus catatan absensi terpilih?')
                        ->modalDescription('Catatan yang dicentang dihapus. Siswa yang catatannya dihapus dapat memindai ulang.'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListGateAttendances::route('/')];
    }
}
