<?php

namespace App\Filament\Resources\GateDuties;

use App\Filament\Resources\GateDuties\Pages\ManageGateDuties;
use App\Models\GateDuty;
use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Penugasan piket gerbang: akun siswa (OSIS) / guru piket dapat memindai hanya pada rentang tanggal & hari yang ditentukan. */
class GateDutyResource extends Resource
{
    protected static ?string $model = GateDuty::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;
    protected static string|UnitEnum|null $navigationGroup = 'Kehadiran';
    protected static ?string $navigationLabel = 'Penugasan Piket';
    protected static ?string $modelLabel = 'penugasan piket';
    protected static ?string $pluralModelLabel = 'Penugasan Piket';
    protected static ?int $navigationSort = 3;

    private const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
    private const TYPES = ['student' => 'Siswa', 'teacher' => 'Guru', 'gate' => 'Petugas'];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    /** @return array<int, string> */
    private static function search(string $q): array
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($q)) . '%';

        return User::query()->whereIn('account_type', array_keys(self::TYPES))
            ->where(fn($w) => $w->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like))
            ->orderBy('name')->limit(30)->get()
            ->mapWithKeys(fn(User $u): array => [$u->id => $u->name . ' · ' . (self::TYPES[$u->account_type] ?? $u->account_type)])->all();
    }

    private static function label(mixed $id): ?string
    {
        $u = User::query()->find($id);

        return $u ? $u->name . ' · ' . (self::TYPES[$u->account_type] ?? $u->account_type) : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('user_ids')->label('Petugas piket')->multiple()->searchable()->required()->visibleOn('create')->columnSpanFull()
                ->getSearchResultsUsing(fn(string $search): array => self::search($search))
                ->getOptionLabelsUsing(fn(array $values): array => collect($values)->mapWithKeys(fn($v): array => [$v => self::label($v) ?? (string) $v])->all())
                ->helperText('Ketik nama siswa OSIS atau guru piket (minimal 2 huruf). Boleh pilih banyak sekaligus. Akun login siswa/guru harus sudah dibuat.'),
            Select::make('user_id')->label('Petugas piket')->searchable()->required()->visibleOn('edit')->columnSpanFull()
                ->getSearchResultsUsing(fn(string $search): array => self::search($search))
                ->getOptionLabelUsing(fn($value): ?string => self::label($value)),
            DatePicker::make('from_date')->label('Mulai tanggal')->native(false)->required()->default(now()->toDateString()),
            DatePicker::make('to_date')->label('Sampai tanggal')->native(false)->required()->afterOrEqual('from_date'),
            CheckboxList::make('days')->label('Hari piket (opsional)')->options(self::DAYS)->columns(4)->columnSpanFull()
                ->helperText('Kosongkan = setiap hari dalam rentang tanggal. Contoh: pilih Senin dan Kamis bila piketnya hanya dua hari itu.'),
            TextInput::make('note')->label('Keterangan')->maxLength(120)->placeholder('Piket OSIS minggu ke-2')->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('from_date', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Petugas')->searchable()->weight('bold')
                    ->description(fn(GateDuty $r): string => self::TYPES[$r->user?->account_type] ?? '-'),
                TextColumn::make('from_date')->label('Mulai')->date('d M Y')->sortable(),
                TextColumn::make('to_date')->label('Sampai')->date('d M Y')->sortable(),
                TextColumn::make('days')->label('Hari')->placeholder('Setiap hari')
                    ->formatStateUsing(fn($state): string => collect((array) $state)->map(fn($d) => mb_substr(self::DAYS[(int) $d] ?? '', 0, 3))->implode(', ')),
                TextColumn::make('state')->label('Status')->badge()
                    ->getStateUsing(fn(GateDuty $r): string => match ($r->status()) {
                        'active' => 'Bertugas hari ini',
                        'off' => 'Bukan hari piket',
                        'soon' => 'Akan datang',
                        default => 'Selesai'
                    })
                    ->color(fn(string $state): string => match ($state) {
                        'Bertugas hari ini' => 'success',
                        'Selesai' => 'gray',
                        default => 'warning'
                    }),
                TextColumn::make('note')->label('Keterangan')->limit(30)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('periode')->label('Periode')->options(['now' => 'Sedang berjalan', 'soon' => 'Akan datang', 'closed' => 'Sudah selesai'])
                    ->query(fn(Builder $q, array $data): Builder => match ($data['value'] ?? null) {
                        'now' => $q->whereDate('from_date', '<=', now('Asia/Jakarta'))->whereDate('to_date', '>=', now('Asia/Jakarta')),
                        'soon' => $q->whereDate('from_date', '>', now('Asia/Jakarta')),
                        'closed' => $q->whereDate('to_date', '<', now('Asia/Jakarta')),
                        default => $q,
                    }),
            ])
            ->paginated([25, 50, 100])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Hapus terpilih')
                        ->modalHeading('Hapus penugasan terpilih?')
                        ->modalDescription('Penugasan yang dicentang dihapus. Akses piket mereka langsung dicabut.'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGateDuties::route('/')];
    }
}
