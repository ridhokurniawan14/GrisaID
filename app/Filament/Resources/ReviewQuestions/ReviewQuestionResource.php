<?php

namespace App\Filament\Resources\ReviewQuestions;

use App\Filament\Resources\ReviewQuestions\Pages\ManageReviewQuestions;
use App\Models\TeacherReviewQuestion;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/** Pertanyaan survei ulasan guru (dinamis). Jawaban diberi bintang 1–5. */
class ReviewQuestionResource extends Resource
{
    protected static ?string $model = TeacherReviewQuestion::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    public static function getModelLabel(): string
    {
        return 'Pertanyaan';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Pertanyaan Ulasan Guru';
    }

    public static function getNavigationLabel(): string
    {
        return 'Pertanyaan Ulasan Guru';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    public static function getNavigationSort(): ?int
    {
        return 30;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('text')->label('Pertanyaan')->required()->maxLength(255)->columnSpanFull()
                ->placeholder('Guru menjelaskan materi dengan jelas'),
            Toggle::make('is_active')->label('Dipakai di survei')->default(true)
                ->helperText('Matikan bila tidak ingin ditampilkan lagi. Pertanyaan yang sudah punya jawaban sebaiknya dimatikan, bukan dihapus.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('text')->label('Pertanyaan')->wrap()->searchable(),
                ToggleColumn::make('is_active')->label('Dipakai'),
                TextColumn::make('answers')->label('Jawaban masuk')->alignEnd()
                    ->getStateUsing(fn (TeacherReviewQuestion $r): int => DB::table('teacher_review_answers')->where('question_id', $r->id)->count()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (TeacherReviewQuestion $r): bool => ! DB::table('teacher_review_answers')->where('question_id', $r->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReviewQuestions::route('/')];
    }
}
