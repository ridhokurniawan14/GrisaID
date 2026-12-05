<x-filament-panels::page>
    @if (! $semester)
        <x-filament::section>Belum ada semester berjalan. Aktifkan satu di menu <b>Semester</b> dulu.</x-filament::section>
    @else
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:1rem">
            <x-filament::section>
                <div style="font-size:.8rem;opacity:.7">Semester</div>
                <div style="font-size:1.4rem;font-weight:800">{{ $semester->name }} {{ $semester->academicYear?->name }}</div>
            </x-filament::section>
            <x-filament::section>
                <div style="font-size:.8rem;opacity:.7">Penugasan (kelas+mapel)</div>
                <div style="font-size:1.9rem;font-weight:800">{{ $diag['totals']['assignments'] }}</div>
                <div style="font-size:.75rem;opacity:.7">{{ $diag['totals']['classes'] }} kelas · {{ $diag['totals']['hours'] }} jam/minggu</div>
            </x-filament::section>
            <x-filament::section>
                <div style="font-size:.8rem;opacity:.7">Jam tersedia per kelas</div>
                <div style="font-size:1.9rem;font-weight:800">{{ $diag['totals']['capacity'] }}<span style="font-size:1rem"> jam/minggu</span></div>
            </x-filament::section>
        </div>

        @if ($diag['totals']['assignments'] === 0)
            <x-filament::section>
                Belum ada beban mengajar. Isi di menu <b>Beban Mengajar</b> (bisa impor Excel) dan <b>Kode &amp; Ketersediaan Guru</b>, lalu kembali ke sini.
            </x-filament::section>
        @endif

        @if ($diag['classes'] || $diag['teachers'] || $diag['noLoad'])
            <x-filament::section heading="Perlu diperiksa sebelum membuat jadwal">
                @foreach ($diag['classes'] as $c)
                    <div style="color:#dc2626">• Kelas <b>{{ $c['name'] }}</b>: {{ $c['hours'] }} jam > kapasitas {{ $diag['totals']['capacity'] }} jam/minggu — tidak akan muat.</div>
                @endforeach
                @foreach ($diag['teachers'] as $t)
                    <div style="color:#dc2626">• Guru <b>{{ $t['name'] }}</b>: {{ $t['hours'] }} jam > jam tersedia {{ $t['avail'] }} (setelah hari libur / maks jam per hari).</div>
                @endforeach
                @if ($diag['noLoad'])
                    <div style="color:#d97706">• Kelas belum punya beban mengajar: {{ implode(', ', array_slice($diag['noLoad'], 0, 20)) }}{{ count($diag['noLoad']) > 20 ? ' …' : '' }}</div>
                @endif
            </x-filament::section>
        @endif

        @if ($result)
            <x-filament::section :heading="$result['complete'] ? 'Hasil: lengkap ✔' : 'Hasil: belum lengkap'">
                <div style="display:flex;flex-wrap:wrap;gap:1.5rem;margin-bottom:.75rem">
                    <div><div style="font-size:.8rem;opacity:.7">Jam ditempatkan</div><div style="font-size:1.6rem;font-weight:800">{{ $result['placed_hours'] }}</div></div>
                    <div><div style="font-size:.8rem;opacity:.7">Jam belum dapat tempat</div><div style="font-size:1.6rem;font-weight:800;color:{{ $result['unplaced_hours'] ? '#dc2626' : '#16a34a' }}">{{ $result['unplaced_hours'] }}</div></div>
                    <div><div style="font-size:.8rem;opacity:.7">Dibuat</div><div style="font-weight:600">{{ $result['at'] }}</div><div style="font-size:.75rem;opacity:.7">mode: {{ $result['mode'] === 'replace' ? 'buat ulang' : 'isi yang kosong' }}</div></div>
                </div>

                @if ($result['unplaced'])
                    <div style="font-weight:700;margin-bottom:.25rem">Belum dapat tempat</div>
                    <ul style="margin:0 0 .75rem 1rem;list-style:disc">
                        @foreach (array_slice($result['unplaced'], 0, 30) as $u)
                            <li>{{ $u['class'] }} · {{ $u['subject'] }} · {{ $u['teacher'] }} — {{ $u['hours'] }} jam<div style="font-size:.75rem;opacity:.7">{{ $u['hint'] }}</div></li>
                        @endforeach
                    </ul>
                    <div style="font-size:.8rem;opacity:.75;margin-bottom:.75rem">Boleh diterapkan dulu lalu sisanya diisi manual di Jadwal Pelajaran, atau perbaiki beban/ketersediaan dan buat ulang.</div>
                @endif

                <div style="display:flex;gap:.5rem">
                    {{ $this->applyAction }}
                    {{ $this->discardAction }}
                </div>
            </x-filament::section>
        @endif

        <x-filament-actions::modals />
    @endif
</x-filament-panels::page>
