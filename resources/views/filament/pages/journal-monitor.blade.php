<x-filament-panels::page>
    @if (! $semester)
        <x-filament::section>Belum ada semester berjalan.</x-filament::section>
    @else
        <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:end">
            <label style="font-size:.85rem">Dari<br><x-filament::input.wrapper><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper></label>
            <label style="font-size:.85rem">Sampai<br><x-filament::input.wrapper><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper></label>
            <span style="font-size:.8rem;opacity:.7">Semester {{ $semester->name }} · hari libur & pertemuan hari ini yang belum selesai tidak dihitung.</span>
        </div>

        @if ($report && $report['total'] > 0)
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
                <x-filament::section><div style="font-size:.8rem;opacity:.7">Pertemuan seharusnya</div><div style="font-size:1.8rem;font-weight:800">{{ $report['total'] }}</div><div style="font-size:.75rem;opacity:.7">{{ $report['days'] }} hari sekolah</div></x-filament::section>
                <x-filament::section><div style="font-size:.8rem;opacity:.7">Sudah diisi</div><div style="font-size:1.8rem;font-weight:800;color:#16a34a">{{ $report['filled'] }}</div></x-filament::section>
                <x-filament::section><div style="font-size:.8rem;opacity:.7">Belum diisi</div><div style="font-size:1.8rem;font-weight:800;color:#dc2626">{{ $report['total'] - $report['filled'] }}</div><div style="font-size:.75rem;opacity:.7">{{ round($report['filled'] / $report['total'] * 100) }}% terisi</div></x-filament::section>
            </div>

            <x-filament::section heading="Per guru (yang belum mengisi paling atas)">
                @foreach ($report['rows'] as $r)
                    <details style="border-bottom:1px solid rgba(127,127,127,.25);padding:.4rem 0">
                        <summary style="cursor:pointer;display:flex;gap:.75rem;align-items:center">
                            <span style="flex:1;font-weight:600">{{ $r['teacher'] }}</span>
                            <span style="font-size:.85rem">{{ $r['filled'] }}/{{ $r['expected'] }}</span>
                            <span style="min-width:3.2rem;text-align:right;font-weight:700;color:{{ $r['missing'] ? '#dc2626' : '#16a34a' }}">{{ $r['pct'] }}%</span>
                        </summary>
                        @if ($r['missing'])
                            <ul style="margin:.4rem 0 .2rem 1.2rem;list-style:disc;font-size:.85rem">
                                @foreach ($r['list'] as $m)
                                    <li>{{ \Carbon\Carbon::parse($m['date'])->locale('id')->translatedFormat('l, j M Y') }} · jam {{ $m['jam'] }} · {{ $m['class'] }} · {{ $m['subject'] }}</li>
                                @endforeach
                            </ul>
                        @else
                            <div style="font-size:.85rem;opacity:.7;margin:.3rem 0 .2rem 1.2rem">Semua pertemuan terisi.</div>
                        @endif
                    </details>
                @endforeach
            </x-filament::section>
        @else
            <x-filament::section>Tidak ada pertemuan terjadwal pada rentang ini (atau jadwal belum diisi).</x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
