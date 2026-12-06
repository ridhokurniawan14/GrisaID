<?php

namespace App\Filament\Pages;

use App\Models\Semester;
use App\Support\JournalMonitor;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

class JournalMonitorPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;
    protected static ?string $title = 'Pantauan Jurnal';
    protected static ?string $navigationLabel = 'Pantauan Jurnal';
    protected static ?string $slug = 'pantauan-jurnal';
    protected string $view = 'filament.pages.journal-monitor';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    public static function getNavigationSort(): ?int
    {
        return 15;
    }

    public function mount(): void
    {
        $this->to ??= now('Asia/Jakarta')->toDateString();
        $this->from ??= now('Asia/Jakarta')->subDays(6)->toDateString();
    }

    protected function getViewData(): array
    {
        $sem = Semester::current();

        return ['semester' => $sem, 'report' => $sem && $this->from && $this->to ? JournalMonitor::build($sem, $this->from, $this->to) : null];
    }
}
