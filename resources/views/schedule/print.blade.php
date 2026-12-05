<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Jadwal Pelajaran · Semester {{ $semester->name }} {{ $semester->academicYear?->name }}</title>
<style>
    @page { size: A4 landscape; margin: 9mm; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; font-size: 9pt; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .toolbar { padding: 10px 14px; background: #eef2ff; border-bottom: 1px solid #c7d2fe; font-size: 13px; display: flex; gap: 12px; align-items: center; }
    .toolbar button { padding: 6px 14px; border-radius: 6px; border: 0; background: #4f46e5; color: #fff; font-weight: 600; cursor: pointer; }
    @media print { .toolbar { display: none; } }
    .sheet { page-break-after: always; break-after: page; padding: 2mm 0 0; }
    .sheet:last-child { page-break-after: auto; break-after: auto; }
    .head { display: flex; align-items: center; gap: 12px; border-bottom: 2px solid #000; padding-bottom: 5px; }
    .head img { width: 17mm; height: 17mm; object-fit: contain; }
    .head .t { flex: 1; text-align: center; }
    .head .school { font-size: 14pt; font-weight: 800; }
    .head .addr { font-size: 8.5pt; }
    h1 { margin: 7px 0 1px; text-align: center; font-size: 13pt; letter-spacing: .3px; }
    .sub { text-align: center; font-size: 9pt; margin-bottom: 6px; }
    .meta { text-align: center; font-size: 9pt; margin-bottom: 6px; font-weight: 600; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    th, td { border: 1px solid #000; padding: 2px 4px; vertical-align: middle; text-align: center; }
    th { background: #d9d9d9; font-size: 9pt; padding: 4px; }
    td.lesson { height: 11.5mm; }
    td.filled { background: #f1f5ff; }
    td.break { background: #e5e5e5; font-size: 7.5pt; height: 6mm; letter-spacing: .4px; }
    .time { font-size: 6.5pt; color: #333; }
    .main { font-size: 9.5pt; font-weight: 700; line-height: 1.1; }
    .sub2 { font-size: 7pt; line-height: 1.1; }
    .foot { margin-top: 5px; font-size: 7.5pt; color: #333; display: flex; justify-content: space-between; }
</style>
</head>
<body>
<div class="toolbar">
    <span>{{ count($sheets) }} lembar · A4 mendatar. Di dialog cetak pilih <b>Simpan sebagai PDF</b> atau printer, <b>Margin: Default</b>, dan nyalakan <b>Grafis latar belakang</b>.</span>
    <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
</div>

@forelse ($sheets as $s)
    <section class="sheet">
        <div class="head">
            @if ($logo) <img src="{{ $logo }}" alt=""> @endif
            <div class="t"><div class="school">{{ $school }}</div><div class="addr">{{ $address }}</div></div>
            @if ($logo) <div style="width:17mm"></div> @endif
        </div>
        <h1>{{ $s['title'] }}</h1>
        <div class="sub">Semester {{ $semester->name }} · Tahun Ajaran {{ $semester->academicYear?->name }}</div>
        @if ($s['meta']) <div class="meta">{{ $s['meta'] }}</div> @endif

        <table>
            <thead>
                <tr>@foreach ($s['grid']['days'] as $d) <th>{{ $dayLabels[$d] }}</th> @endforeach</tr>
            </thead>
            <tbody>
                @foreach ($s['grid']['rows'] as $row)
                    <tr>
                        @foreach ($s['grid']['days'] as $d)
                            @php $c = $row[$d]; @endphp
                            @if ($c === null)
                                <td class="lesson"></td>
                            @elseif ($c['type'] === 'covered')
                                {{-- tercakup rowspan di atas --}}
                            @elseif ($c['type'] === 'break')
                                <td class="break">{{ $c['label'] }} · {{ $c['time'] }}</td>
                            @else
                                <td class="lesson {{ $c['filled'] ? 'filled' : '' }}" @if ($c['span'] > 1) rowspan="{{ $c['span'] }}" @endif>
                                    <div class="time">{{ $c['label'] }} · {{ $c['time'] }}</div>
                                    @if ($c['filled'])
                                        <div class="main">{{ $c['main'] }}</div>
                                        @if ($c['sub']) <div class="sub2">{{ $c['sub'] }}</div> @endif
                                    @endif
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="foot"><span>GrisaID · Jadwal berlaku semester {{ $semester->name }} {{ $semester->academicYear?->name }}</span><span>Dicetak {{ now()->translatedFormat('d F Y') }}</span></div>
    </section>
@empty
    <p style="padding:20px">Belum ada jadwal untuk dicetak.</p>
@endforelse
</body>
</html>
