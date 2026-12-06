<?php

namespace App\Filament\Resources\ReviewQuestions\Pages;

use App\Filament\Resources\ReviewQuestions\ReviewQuestionResource;
use App\Models\TeacherReviewQuestion;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageReviewQuestions extends ManageRecords
{
    protected static string $resource = ReviewQuestionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(fn (array $data): array => $data + ['sort' => (int) TeacherReviewQuestion::query()->max('sort') + 1]),
        ];
    }
}
