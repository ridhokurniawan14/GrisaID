<x-filament-panels::page>
    @if (! $semester)
        <x-filament::section>Belum ada semester berjalan. Aktifkan satu di menu <b>Semester</b> dulu.</x-filament::section>
    @else
        <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center">
            <div style="display:inline-flex;border:1px solid rgba(127,127,127,.35);border-radius:.6rem;overflow:hidden">
                <button type="button" wire:click="$set('mode','kelas')" style="padding:.4rem .9rem;font-weight:600;{{ $mode === 'kelas' ? 'background:rgba(99,102,241,.18)' : '' }}">Per kelas</button>
                <button type="button" wire:click="$set('mode','guru')" style="padding:.4rem .9rem;font-weight:600;{{ $mode === 'guru' ? 'background:rgba(99,102,241,.18)' : '' }}">Per guru</button>
            </div>

            @if ($mode === 'guru')
                <x-filament::input.wrapper style="min-width:260px" wire:key="wrap-guru">
                    <x-filament::input.select wire:model.live="teacherId" wire:key="sel-guru">
                        <option value="">— pilih guru —</option>
                        @foreach ($teachers as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                @if ($hours !== null && $teacherId) <span style="font-weight:700">{{ $hours }} jam / minggu</span> @endif
            @else
                <x-filament::input.wrapper style="min-width:200px" wire:key="wrap-kelas">
                    <x-filament::input.select wire:model.live="classroomId" wire:key="sel-kelas">
                        @foreach ($classrooms as $c) <option value="{{ $c->id }}">{{ $c->name }}</option> @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            @endif

            <span style="font-size:.8rem;opacity:.7">Semester {{ $semester->name }} · {{ $semester->academicYear?->name }}</span>
        </div>

        @if (collect($days)->every(fn ($d) => $d['lessons']->isEmpty()))
            <x-filament::section>Belum ada jam pelajaran. Isi dulu di menu <b>Jam Pelajaran</b>.</x-filament::section>
        @else
            <x-filament::section>
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:separate;border-spacing:6px;table-layout:fixed;min-width:640px">
                        <thead>
                            <tr>
                                <th style="width:42px"></th>
                                @foreach ($days as $iso => $d)
                                    <th style="text-align:left;padding:.25rem .4rem;font-size:.85rem">{{ $d['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @for ($i = 0; $i < $rows; $i++)
                                <tr>
                                    <td style="font-weight:700;text-align:center;opacity:.7">{{ $i + 1 }}</td>
                                    @foreach ($days as $iso => $d)
                                        @php $p = $d['lessons'][$i] ?? null; $grp = $p ? $entries->get($iso.'-'.$p->id) : null; $e = $grp?->first(); @endphp
                                        <td style="vertical-align:top">
                                            @if (! $p)
                                                <div style="min-height:62px;border-radius:.6rem;background:rgba(127,127,127,.07)"></div>
                                            @else
                                                @php
                                                    $click = $mode === 'kelas'
                                                        ? "mountAction('cell', { day: {$iso}, period: {$p->id} })"
                                                        : ($teacherId && (! $grp || $grp->count() < 2) ? "mountAction('cellGuru', { day: {$iso}, period: {$p->id}, id: 0 })" : null);
                                                @endphp
                                                <div @if ($click) wire:click="{{ $click }}" @endif
                                                     style="position:relative;min-height:62px;border-radius:.6rem;padding:.35rem .5rem;border:1px solid rgba(127,127,127,.3);{{ $e ? 'background:rgba(99,102,241,.12);' : '' }}{{ $click ? 'cursor:pointer' : '' }}">
                                                    <div style="font-size:.65rem;opacity:.6">{{ substr((string) $p->start_time, 0, 5) }}–{{ substr((string) $p->end_time, 0, 5) }}</div>
                                                    @if ($mode === 'kelas' && $e)
                                                        <div style="font-size:.8rem;font-weight:700;line-height:1.15">{{ $e->subject?->label() }}</div>
                                                        <div style="font-size:.7rem;opacity:.75;line-height:1.15">{{ $e->teacher?->full_name }}</div>
                                                        <button type="button" wire:click.stop="mountAction('clear', { id: {{ $e->id }} })" title="Kosongkan" style="position:absolute;top:2px;right:6px;opacity:.55;font-size:.9rem">×</button>
                                                    @elseif ($mode === 'guru' && $grp)
                                                        @foreach ($grp as $g)
                                                            <div wire:click.stop="mountAction('cellGuru', { day: {{ $iso }}, period: {{ $p->id }}, id: {{ $g->id }} })" style="position:relative;cursor:pointer;padding-right:14px;{{ ! $loop->first ? 'margin-top:.2rem;padding-top:.2rem;border-top:1px dashed rgba(127,127,127,.4);' : '' }}">
                                                                <div style="font-size:.8rem;font-weight:700;line-height:1.15">{{ $g->classroom?->name }}</div>
                                                                <div style="font-size:.7rem;opacity:.75;line-height:1.15">{{ $g->subject?->label() }}</div>
                                                                <button type="button" wire:click.stop="mountAction('clear', { id: {{ $g->id }} })" title="Kosongkan" style="position:absolute;top:0;right:0;opacity:.55;font-size:.9rem">×</button>
                                                            </div>
                                                        @endforeach
                                                    @elseif ($mode === 'kelas' || $teacherId)
                                                        <div style="opacity:.35;font-size:1.1rem">+</div>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
