<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Students\StudentResource;
use App\Support\DataQuality;
use App\Support\DataQualityExport;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** Menu "Kualitas Data" (Data Master): ringkasan kelengkapan data siswa aktif + daftar siswa per masalah + unduh CSV. */
class DataQualityPage extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;
    protected static ?string $title = 'Kualitas Data';
    protected static ?string $slug = 'kualitas-data';
    protected string $view = 'filament.pages.data-quality';

    #[Url]
    public string $check = 'nisn_kosong';

    public string $search = '';

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 5;
    }

    /** Lencana menu: jumlah siswa yang masih punya masalah "penting" (disimpan 10 menit). */
    public static function getNavigationBadge(): ?string
    {
        $n = Cache::remember('dq.badge', 600, fn() => DataQuality::summary()['issues']);

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function updatedCheck(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    private function listQuery()
    {
        $term = trim($this->search);

        return DataQuality::query($this->check)
            ->when($term !== '', fn($q) => $q->where(fn($w) => $w->where('full_name', 'ilike', "%{$term}%")->orWhere('nisn', 'like', "%{$term}%")))
            ->with(['guardians', 'currentEnrollment.classroom'])
            ->orderBy('full_name');
    }

    protected function getViewData(): array
    {
        $checks = DataQuality::checks();

        if (! isset($checks[$this->check])) {
            $this->check = 'nisn_kosong';
        }

        $summary = DataQuality::summary();
        Cache::put('dq.badge', $summary['issues'], 600);

        return [
            'summary' => $summary,
            'checks' => $checks,
            'students' => $this->listQuery()->paginate(25),
            'editUrl' => fn($s) => StudentResource::getUrl('edit', ['record' => $s]),
        ];
    }

    /** Excel daftar siswa pada pemeriksaan yang sedang dibuka (ikut pencarian). */
    public function download()
    {
        return DataQualityExport::check($this->listQuery(), DataQuality::checks()[$this->check]['label'] ?? 'Kualitas data');
    }

    /** Paket untuk operator Dapodik: lembar "Siap Dapodik" (data lengkap) + "Perlu dilengkapi". */
    public function exportDapodik()
    {
        return DataQualityExport::dapodik();
    }
}
