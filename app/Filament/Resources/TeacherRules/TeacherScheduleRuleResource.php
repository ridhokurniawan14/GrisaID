<?php

namespace App\Filament\Resources\TeacherRules;

use App\Filament\Resources\TeacherRules\Pages\ManageTeacherScheduleRules;
use App\Models\BellPattern;
use App\Models\Teacher;
use App\Models\TeacherScheduleRule;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Kode guru (seperti di aSc) dan batasan mengajar: hari tidak bisa, maksimal jam per hari. */
class TeacherScheduleRuleResource extends Resource
{
    protected static ?string $model = TeacherScheduleRule::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    public static function getModelLabel(): string
    {
        return 'Kode & ketersediaan guru';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Kode & Ketersediaan Guru';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 12;
    }

    public static function form(Schema $schema): Schema
    {
        $days = collect(array_map('intval', (array) config('grisa.school_days', [1, 2, 3, 4, 5])))->mapWithKeys(fn(int $d) => [$d => BellPattern::DAYS[$d] ?? (string) $d])->all();

        return $schema->components([
            Select::make('teacher_id')->label('Guru')->required()->searchable()
                ->options(fn(): array => Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(fn(Teacher $t) => [$t->id => $t->full_name])->all())
                ->rules([fn($record): \Closure => function (string $attribute, $value, \Closure $fail) use ($record): void {
                    if (TeacherScheduleRule::query()->where('teacher_id', $value)->when($record, fn($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                        $fail('Guru ini sudah punya pengaturan. Edit barisnya saja.');
                    }
                }]),
            TextInput::make('code')->label('Kode guru')->maxLength(12)->helperText('Mis. IN, MT, KKT. Dipakai di Excel beban mengajar.')
                ->rules([fn($record): \Closure => function (string $attribute, $value, \Closure $fail) use ($record): void {
                    if (filled($value) && TeacherScheduleRule::query()->whereRaw('upper(code) = ?', [mb_strtoupper(trim((string) $value))])->when($record, fn($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                        $fail('Kode ini sudah dipakai guru lain.');
                    }
                }]),
            CheckboxList::make('off_days')->label('Tidak bisa mengajar pada hari')->options($days)->columns(5)->columnSpanFull(),
            TextInput::make('max_per_day')->label('Maksimal jam per hari')->numeric()->minValue(1)->maxValue(15)->helperText('Kosong = tanpa batas.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kode')->badge()->searchable(),
                TextColumn::make('teacher.full_name')->label('Guru')->wrap()->searchable(query: fn(Builder $q, string $s) => $q->whereHas('teacher', fn($t) => $t->where('name', 'ilike', "%{$s}%"))),
                TextColumn::make('off')->label('Libur mengajar')->state(fn(TeacherScheduleRule $r): string => collect($r->off_days ?? [])->map(fn($d) => BellPattern::DAYS[(int) $d] ?? '?')->implode(', ') ?: '—'),
                TextColumn::make('max_per_day')->label('Maks jam/hari')->placeholder('—'),
            ])
            ->defaultSort('code')
            ->paginated([25, 50, 100])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('teacher');
    }

    public static function getPages(): array
    {
        return ['index' => ManageTeacherScheduleRules::route('/')];
    }
}
