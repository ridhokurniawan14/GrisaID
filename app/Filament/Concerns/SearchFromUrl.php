<?php

namespace App\Filament\Concerns;

/**
 * Membaca ?tableSearch=... dari URL saat halaman daftar dibuka (dipakai pencarian umum),
 * sehingga tabel langsung tersaring. Livewire otomatis memanggil mountSearchFromUrl() karena nama trait-nya.
 */
trait SearchFromUrl
{
    public function mountSearchFromUrl(): void
    {
        $term = request()->query('tableSearch');

        if (is_string($term) && $term !== '') {
            $this->tableSearch = mb_substr($term, 0, 100);
        }
    }
}
