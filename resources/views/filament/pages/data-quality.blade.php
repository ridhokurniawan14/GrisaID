<x-filament-panels::page>
    @php
        $tone = fn($n, $level) => $n === 0 ? 'success' : ($level === 'penting' ? 'danger' : 'warning');
        $pct = $summary['percent'];
    @endphp

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem">
        <x-filament::section>
            <div style="font-size:.8rem;opacity:.7">Siswa aktif</div>
            <div style="font-size:1.9rem;font-weight:800">{{ number_format($summary['total'], 0, ',', '.') }}</div>
        </x-filament::section>
        <x-filament::section>
            <div style="font-size:.8rem;opacity:.7">Siap disetor ke Dapodik</div>
            <div style="font-size:1.9rem;font-weight:800">{{ $pct }}<span style="font-size:1rem">%</span></div>
            <div
                style="height:6px;border-radius:999px;background:rgba(127,127,127,.25);margin-top:.4rem;overflow:hidden">
                <div style="height:100%;width:{{ $pct }}%;background:#10b981"></div>
            </div>
            <div style="font-size:.75rem;opacity:.7;margin-top:.35rem">
                {{ number_format($summary['ready'], 0, ',', '.') }} siswa tanpa masalah “penting”</div>
            <div style="margin-top:.6rem"><x-filament::button size="sm" icon="heroicon-o-arrow-down-tray"
                    wire:click="exportDapodik" wire:loading.attr="disabled" wire:target="exportDapodik">Ekspor Excel
                    untuk operator Dapodik</x-filament::button></div>
        </x-filament::section>
        <x-filament::section>
            <div style="font-size:.8rem;opacity:.7">Perlu dilengkapi</div>
            <div style="font-size:1.9rem;font-weight:800">{{ number_format($summary['issues'], 0, ',', '.') }}</div>
            <div style="font-size:.75rem;opacity:.7">siswa dengan minimal satu masalah “penting”</div>
        </x-filament::section>
    </div>

    <div style="display:grid;grid-template-columns:minmax(260px,340px) 1fr;gap:1rem;align-items:start">
        <x-filament::section heading="Pemeriksaan">
            <div style="display:flex;flex-direction:column;gap:.35rem">
                @foreach ($checks as $key => $c)
                    @php $n = $summary['counts'][$key]; @endphp
                    <button type="button" wire:click="$set('check', '{{ $key }}')"
                        style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;text-align:left;padding:.5rem .65rem;border-radius:.6rem;border:1px solid {{ $check === $key ? 'rgb(245,158,11)' : 'rgba(127,127,127,.25)' }};background:{{ $check === $key ? 'rgba(245,158,11,.1)' : 'transparent' }};cursor:pointer;color:inherit">
                        <span style="font-size:.85rem">{{ $c['label'] }}<br><span
                                style="font-size:.7rem;opacity:.6">{{ $c['level'] === 'penting' ? 'Penting' : 'Disarankan' }}</span></span>
                        <x-filament::badge
                            :color="$tone($n, $c['level'])">{{ $n === 0 ? '✓' : number_format($n, 0, ',', '.') }}</x-filament::badge>
                    </button>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">{{ $checks[$check]['label'] }}</x-slot>
            <x-slot name="description">{{ $checks[$check]['hint'] }}</x-slot>

            <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.75rem">
                <input type="search" wire:model.live.debounce.400ms="search" placeholder="Cari nama atau NISN"
                    style="flex:1;min-width:180px;padding:.5rem .7rem;border-radius:.6rem;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit">
                <x-filament::button color="gray" icon="heroicon-o-arrow-down-tray" wire:click="download"
                    wire:loading.attr="disabled" wire:target="download">Unduh Excel</x-filament::button>
            </div>

            @if ($students->isEmpty())
                <p style="padding:1.5rem;text-align:center;opacity:.7">Tidak ada siswa dengan masalah ini. 🎉</p>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.85rem">
                        <thead>
                            <tr style="text-align:left;opacity:.7;font-size:.75rem">
                                <th style="padding:.4rem">Nama</th>
                                <th style="padding:.4rem">Kelas</th>
                                <th style="padding:.4rem">NISN</th>
                                <th style="padding:.4rem">Yang perlu dilengkapi</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($students as $s)
                                <tr style="border-top:1px solid rgba(127,127,127,.2)">
                                    <td style="padding:.5rem .4rem;font-weight:600">{{ $s->full_name }}</td>
                                    <td style="padding:.5rem .4rem">
                                        {{ $s->currentEnrollment?->classroom?->name ?? '—' }}</td>
                                    <td style="padding:.5rem .4rem;font-variant-numeric:tabular-nums">
                                        {{ $s->nisn ?: '—' }}</td>
                                    <td style="padding:.5rem .4rem">
                                        <div style="display:flex;gap:.25rem;flex-wrap:wrap">
                                            @foreach (\App\Support\DataQuality::missing($s) as $m)
                                                <x-filament::badge size="sm"
                                                    color="warning">{{ $m }}</x-filament::badge>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td style="padding:.5rem .4rem;text-align:right"><x-filament::link
                                            :href="$editUrl($s)">Lengkapi</x-filament::link></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div style="margin-top:.75rem"><x-filament::pagination :paginator="$students" /></div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
