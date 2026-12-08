<x-filament-panels::page>
    @if (! $semester)
        <x-filament::section>Belum ada semester berjalan.</x-filament::section>
    @else
        <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:end">
            <label style="font-size:.85rem">Kelas<br>
                <x-filament::input.wrapper><x-filament::input.select wire:model.live="classroomId">
                    <option value="">— semua —</option>
                    @foreach ($classes as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
                </x-filament::input.select></x-filament::input.wrapper></label>
            <label style="font-size:.85rem">Guru<br>
                <x-filament::input.wrapper><x-filament::input.select wire:model.live="teacherId">
                    <option value="">— semua —</option>
                    @foreach ($teachers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
                </x-filament::input.select></x-filament::input.wrapper></label>
            <label style="font-size:.85rem">Mapel<br>
                <x-filament::input.wrapper><x-filament::input.select wire:model.live="subjectId">
                    <option value="">— semua —</option>
                    @foreach ($subjects as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
                </x-filament::input.select></x-filament::input.wrapper></label>
            <label style="font-size:.85rem;display:flex;gap:.4rem;align-items:center;padding-bottom:.6rem"><input type="checkbox" wire:model.live="merge"> Gabungkan semua mapel per kelas</label>
        </div>
        <x-filament::section><b>Rekap kumulatif satu semester</b> ({{ $semester->name }}): jumlah semua pertemuan dari awal semester sampai hari ini, dihitung dari jurnal yang diisi guru. S = sakit, I = izin, A = alpa (per pertemuan). Klik nama siswa untuk melihat tanggalnya.</x-filament::section>

        @if (! $filtered)
            <x-filament::section>Pilih minimal <b>kelas</b> atau <b>guru</b> terlebih dahulu.</x-filament::section>
        @elseif (! count($groups))
            <x-filament::section>Belum ada jurnal pada pilihan ini.</x-filament::section>
        @else
            @foreach ($groups as $g)
                <x-filament::section>
                    <x-slot name="heading">{{ $g['class'] }} · {{ $g['subject'] }}@if ($g['teacher']) <span style="font-weight:400;font-size:.85rem">— {{ $g['teacher'] }}</span>@endif</x-slot>
                    <div style="font-size:.85rem;margin-bottom:.5rem">
                        {{ $g['meetings'] }} pertemuan ·
                        <b style="color:#d97706">S {{ $g['totals']['sakit'] }}</b> ·
                        <b style="color:#0284c7">I {{ $g['totals']['izin'] }}</b> ·
                        <b style="color:#dc2626">A {{ $g['totals']['alpa'] }}</b>
                    </div>
                    @forelse ($g['students'] as $s)
                        <details style="border-bottom:1px solid rgba(127,127,127,.25);padding:.35rem 0">
                            <summary style="cursor:pointer;display:flex;gap:.75rem;align-items:center">
                                <span style="flex:1;font-weight:600">{{ $s['name'] }} <span style="font-weight:400;font-size:.75rem;opacity:.6">{{ $s['nisn'] }}</span></span>
                                <span style="font-size:.85rem;color:#d97706">S {{ $s['sakit'] }}</span>
                                <span style="font-size:.85rem;color:#0284c7">I {{ $s['izin'] }}</span>
                                <span style="font-size:.85rem;color:#dc2626;font-weight:700">A {{ $s['alpa'] }}</span>
                            </summary>
                            <ul style="margin:.4rem 0 .2rem 1.2rem;list-style:disc;font-size:.85rem">
                                @foreach ($s['details'] as $d)
                                    <li>{{ \Carbon\Carbon::parse($d['date'])->locale('id')->translatedFormat('l, j M Y') }} · jam {{ $d['jam'] }}@if ($d['subject']) · {{ $d['subject'] }}@endif · <b>{{ strtoupper(substr($d['status'], 0, 1)) }}</b>@if ($d['note']) · {{ $d['note'] }}@endif</li>
                                @endforeach
                            </ul>
                        </details>
                    @empty
                        <div style="font-size:.85rem;opacity:.7">Tidak ada siswa yang sakit, izin, atau alpa.</div>
                    @endforelse
                </x-filament::section>
            @endforeach
        @endif
    @endif
</x-filament-panels::page>
