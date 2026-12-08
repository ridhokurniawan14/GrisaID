@php
    $bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $tgl = fn (string $d): string => (int) substr($d, 8, 2).' '.$bulan[(int) substr($d, 5, 2) - 1].' '.substr($d, 0, 4);
    $pend = fn (string $d): string => substr($d, 8, 2).'/'.substr($d, 5, 2);
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap Ketidakhadiran Siswa per Mapel</title>
<style>
    @page { margin: 26px 32px 44px 32px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #111827; }
    .kop { width: 100%; border-bottom: 2.5px solid #111827; padding-bottom: 6px; margin-bottom: 8px; }
    .kop td { vertical-align: middle; }
    .logo { width: 50px; height: 50px; }
    .inst { font-size: 14pt; font-weight: bold; }
    .addr { font-size: 8pt; color: #4B5563; }
    h1 { font-size: 12pt; margin: 4px 0 2px 0; text-align: center; text-transform: uppercase; }
    .sub { font-size: 8.5pt; text-align: center; margin: 0 0 8px 0; }
    h2 { font-size: 10pt; margin: 12px 0 2px 0; }
    .meta { font-size: 8.5pt; color: #374151; margin-bottom: 4px; }
    table.data { width: 100%; border-collapse: collapse; margin-top: 4px; }
    table.data th { background: #E5E7EB; padding: 4px; border: 1px solid #6B7280; text-align: center; }
    table.data td { padding: 3px 4px; border: 1px solid #9CA3AF; vertical-align: top; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    .c { text-align: center; }
    .grp { page-break-inside: auto; }
</style>
</head>
<body>
<table class="kop">
    <tr>
        @if ($brand['logo'])<td style="width:60px;"><img class="logo" src="{{ $brand['logo'] }}" alt=""></td>@endif
        <td style="text-align:center;">
            <div class="inst">{{ $brand['name'] }}</div>
            @if ($brand['address'] !== '' || $brand['phone'] !== '')
                <div class="addr">{{ $brand['address'] }}@if ($brand['phone'] !== '') · Telp. {{ $brand['phone'] }}@endif</div>
            @endif
        </td>
    </tr>
</table>
<h1>Rekap Ketidakhadiran Siswa per Mapel</h1>
<p class="sub">Semester {{ $semester }} · dihitung dari jurnal mengajar · dicetak {{ $tgl(now('Asia/Jakarta')->toDateString()) }}</p>

@foreach ($groups as $g)
    <div class="grp">
        <h2>{{ $g['class'] }} · {{ $g['subject'] }}</h2>
        <div class="meta">@if ($g['teacher'])Guru: {{ $g['teacher'] }} · @endif{{ $g['meetings'] }} pertemuan · Sakit {{ $g['totals']['sakit'] }} · Izin {{ $g['totals']['izin'] }} · Alpa {{ $g['totals']['alpa'] }}</div>
        @if (count($g['students']))
            <table class="data">
                <thead><tr><th style="width:22px">No</th><th>Nama siswa</th><th style="width:62px">NISN</th><th style="width:22px">S</th><th style="width:22px">I</th><th style="width:22px">A</th><th style="width:210px">Tanggal (S/I/A)</th></tr></thead>
                <tbody>
                    @foreach ($g['students'] as $i => $s)
                        <tr>
                            <td class="c">{{ $i + 1 }}</td>
                            <td>{{ $s['name'] }}</td>
                            <td class="c">{{ $s['nisn'] }}</td>
                            <td class="c">{{ $s['sakit'] }}</td>
                            <td class="c">{{ $s['izin'] }}</td>
                            <td class="c"><b>{{ $s['alpa'] }}</b></td>
                            <td style="font-size:7.5pt">{{ collect($s['details'])->map(fn ($d) => $pend($d['date']).' ('.strtoupper(substr($d['status'], 0, 1)).')')->implode(', ') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div style="font-size:8.5pt;color:#6B7280">Tidak ada siswa yang sakit, izin, atau alpa.</div>
        @endif
    </div>
@endforeach
</body>
</html>
