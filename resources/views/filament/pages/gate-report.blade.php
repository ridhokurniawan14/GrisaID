<x-filament-panels::page>
    @php
        $cell = 'padding:.5rem .6rem;border-bottom:1px solid rgba(128,128,128,.25);';
        $th = $cell.'font-weight:600;font-size:.75rem;text-align:center;white-space:nowrap';
        $muted = 'font-size:.75rem;color:var(--gray-500)';
        $pill = fn (int $n, string $color) => $n > 0 ? "color:{$color};font-weight:700" : 'color:var(--gray-400)';
    @endphp

    <x-filament::section :compact="true">
        <x-slot name="heading">Periode</x-slot>
        <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:end">
            <div>
                <div style="{{ $muted }};margin-bottom:.25rem">Dari</div>
                <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper>
            </div>
            <div>
                <div style="{{ $muted }};margin-bottom:.25rem">Sampai</div>
                <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                <x-filament::button size="sm" color="gray" wire:click="preset('today')">Hari ini</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="preset('7')">7 hari</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="preset('month')">Bulan ini</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="preset('lastmonth')">Bulan lalu</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="preset('semester')">Semester ini</x-filament::button>
            </div>
        </div>
        <p style="{{ $muted }};margin-top:.75rem">
            {{ $report['school_days'] }} hari sekolah pada periode ini (hari yang ada siswa tercatat hadir/terlambat; Minggu tidak dihitung).
            Alpa = hari sekolah tanpa catatan hadir/sakit/izin. Gunakan tombol <b>Unduh PDF</b> di kanan atas untuk mencetak per kelas.
        </p>
    </x-filament::section>

    <x-filament::section :compact="true">
        <x-slot name="heading">Rekap per kelas</x-slot>
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.875rem">
                <thead>
                    <tr>
                        <th style="{{ $th }};text-align:left">Kelas</th>
                        <th style="{{ $th }}">Wali kelas</th>
                        <th style="{{ $th }}">Siswa</th>
                        <th style="{{ $th }}">Hadir</th>
                        <th style="{{ $th }}">Terlambat</th>
                        <th style="{{ $th }}">Sakit</th>
                        <th style="{{ $th }}">Izin</th>
                        <th style="{{ $th }}">Alpa</th>
                        <th style="{{ $th }}">% Hadir</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['classes'] as $c)
                        <tr>
                            <td style="{{ $cell }};font-weight:600">{{ $c['name'] }}</td>
                            <td style="{{ $cell }};{{ $muted }}">{{ $c['homeroom'] ?? '-' }}</td>
                            <td style="{{ $cell }};text-align:center">{{ $c['count'] }}</td>
                            <td style="{{ $cell }};text-align:center;{{ $pill($c['hadir'], '#16a34a') }}">{{ $c['hadir'] }}</td>
                            <td style="{{ $cell }};text-align:center;{{ $pill($c['terlambat'], '#d97706') }}">{{ $c['terlambat'] }}</td>
                            <td style="{{ $cell }};text-align:center;{{ $pill($c['sakit'], '#0284c7') }}">{{ $c['sakit'] }}</td>
                            <td style="{{ $cell }};text-align:center;{{ $pill($c['izin'], '#7c3aed') }}">{{ $c['izin'] }}</td>
                            <td style="{{ $cell }};text-align:center;{{ $pill($c['alpa'], '#dc2626') }}">{{ $c['alpa'] }}</td>
                            <td style="{{ $cell }};text-align:center;font-weight:700">{{ $c['pct'] }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" style="{{ $cell }};text-align:center;{{ $muted }}">Belum ada data pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    @if ($top !== [])
        <x-filament::section :compact="true">
            <x-slot name="heading">Siswa dengan alpa terbanyak</x-slot>
            <table style="width:100%;border-collapse:collapse;font-size:.875rem">
                @foreach ($top as $i => $s)
                    <tr>
                        <td style="{{ $cell }};width:2rem;{{ $muted }}">{{ $i + 1 }}</td>
                        <td style="{{ $cell }}"><span style="font-weight:600">{{ $s['name'] }}</span> <span style="{{ $muted }}">· {{ $s['class'] }}</span></td>
                        <td style="{{ $cell }};text-align:right;color:#dc2626;font-weight:700">{{ $s['alpa'] }} alpa</td>
                    </tr>
                @endforeach
            </table>
        </x-filament::section>
    @endif

    <x-filament-actions::modals />
</x-filament-panels::page>
