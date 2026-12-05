<?php

namespace App\Filament\Resources\BellPatterns;

use App\Filament\Resources\BellPatterns\Pages\ManageBellPatterns;
use App\Models\BellPattern;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Jam pelajaran: pola per kelompok hari (mis. Senin–Kamis dan Jumat), berisi jam ke-1…N dan istirahat/ibadah. Dasar jadwal mapel & jurnal guru. */
class BellPatternResource extends Resource
{
    protected static ?string $model = BellPattern::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    public static function getModelLabel(): string
    {
        return 'Pola jam';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Jam Pelajaran';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 8;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama pola')->required()->maxLength(60)->placeholder('Senin–Kamis'),
            CheckboxList::make('days')->label('Berlaku di hari')->required()->columns(4)->options(BellPattern::DAYS)
                ->rules([fn ($record): \Closure => function (string $attribute, $value, \Closure $fail) use ($record): void {
                    foreach (BellPattern::query()->when($record, fn ($q) => $q->whereKeyNot($record->id))->get() as $other) {
                        $dup = array_intersect(array_map('intval', (array) $value), array_map('intval', (array) $other->days));
                        if ($dup) {
                            $fail('Hari '.collect($dup)->map(fn ($d) => BellPattern::DAYS[$d])->implode(', ').' sudah dipakai pola "'.$other->name.'".');

                            return;
                        }
                    }
                }]),
            Repeater::make('periods')->label('Jam')->relationship()->orderColumn('sort')->reorderable()->addActionLabel('Tambah jam')
                ->columns(7)->columnSpanFull()->defaultItems(0)->minItems(1)
                ->schema([
                    TextInput::make('label')->label('Nama')->required()->maxLength(40)->placeholder('Jam ke-1')->columnSpan(2),
                    TimePicker::make('start_time')->label('Mulai')->seconds(false)->required()->columnSpan(2),
                    TimePicker::make('end_time')->label('Selesai')->seconds(false)->required()->columnSpan(2),
                    Toggle::make('is_break')->label('Bukan jam pelajaran')->helperText('Istirahat/ibadah')->inline(false),
                ])
                ->rules([fn (): \Closure => function (string $attribute, $value, \Closure $fail): void {
                    $prevEnd = null;
                    foreach (array_values((array) $value) as $i => $p) {
                        $s = substr((string) ($p['start_time'] ?? ''), 0, 5);
                        $e = substr((string) ($p['end_time'] ?? ''), 0, 5);
                        $n = $i + 1;
                        if ($s !== '' && $e !== '' && $e <= $s) {
                            $fail("Baris {$n}: jam selesai harus setelah jam mulai.");

                            return;
                        }
                        if ($prevEnd !== null && $s !== '' && $s < $prevEnd) {
                            $fail("Baris {$n}: bertabrakan dengan baris sebelumnya (urutkan dari pagi ke siang).");

                            return;
                        }
                        $prevEnd = $e !== '' ? $e : $prevEnd;
                    }
                }]),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Pola')->weight('bold'),
                TextColumn::make('days_label')->label('Hari')->state(fn (BellPattern $r): string => $r->daysLabel()),
                TextColumn::make('lessons')->label('Jam pelajaran')
                    ->state(fn (BellPattern $r): string => $r->periods->where('is_break', false)->count().' jam'),
                TextColumn::make('range')->label('Waktu')
                    ->state(fn (BellPattern $r): string => $r->periods->isEmpty() ? '—' : substr((string) $r->periods->first()->start_time, 0, 5).' – '.substr((string) $r->periods->last()->end_time, 0, 5)),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with('periods'))
            ->recordActions([EditAction::make()->modalWidth('4xl'), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBellPatterns::route('/')];
    }
}
