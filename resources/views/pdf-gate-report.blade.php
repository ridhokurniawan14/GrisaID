@php
    $bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $tgl = fn (string $d): string => (int) substr($d, 8, 2).' '.$bulan[(int) substr($d, 5, 2) - 1].' '.substr($d, 0, 4);
    $periode = $report['from'] === $report['to'] ? $tgl($report['from']) : $tgl($report['from']).' s/d '.$tgl($report['to']);
    $printed = $tgl(now()->toDateString());
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Laporan Absensi Gerbang</title>
<style>
    @page { margin: 28px 32px 46px 32px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #111827; }
    .kop { width: 100%; border-bottom: 2.5px solid #111827; padding-bottom: 6px; margin-bottom: 10px; }
    .kop td { vertical-align: middle; }
    .logo { width: 52px; height: 52px; }
    .inst { font-size: 14pt; font-weight: bold; }
    .addr { font-size: 8pt; color: #4B5563; }
    h1 { font-size: 12pt; margin: 4px 0 2px 0; text-align: center; text-transform: uppercase; }
    .sub { font-size: 8.5pt; color: #374151; margin: 0 0 1px 0; text-align: center; }
    table.data { width: 100%; border-collapse: collapse; margin-top: 10px; }
    table.data th { background: #E5E7EB; font-weight: bold; padding: 5px 4px; border: 1px solid #6B7280; text-align: center; }
    table.data td { padding: 3.5px 4px; border: 1px solid #9CA3AF; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    .c { text-align: center; } .r { text-align: right; }
    tr.total td { background: #F3F4F6; font-weight: bold; border-top: 2px solid #111827; }
    .ttd { width: 100%; margin-top: 26px; page-break-inside: avoid; }
    .ttd td { vertical-align: top; }
    .note { font-size: 7pt; color: #6B7280; margin-top: 8px; font-style: italic; }
    .pb { page-break-after: always; }
</style>
</head>
<body>
@php
    $sections = [];
    if ($withSummary) { $sections[] = 'summary'; }
    foreach ($report['classes'] as $c) { $sections[] = $c; }
@endphp

@foreach ($sections as $idx => $sec)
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

    @if ($sec === 'summary')
        <h1>Rekap Absensi Gerbang — Seluruh Kelas</h1>
        <p class="sub">Periode {{ $periode }} · {{ $report['school_days'] }} hari sekolah</p>
        <table class="data">
            <thead><tr><th style="width:24px">No</th><th>Kelas</th><th>Wali Kelas</th><th>Siswa</th><th>Hadir</th><th>Terlambat</th><th>Sakit</th><th>Izin</th><th>Alpa</th><th>% Hadir</th></tr></thead>
            <tbody>
                @php $t = ['count'=>0,'hadir'=>0,'terlambat'=>0,'sakit'=>0,'izin'=>0,'alpa'=>0]; @endphp
                @foreach ($report['classes'] as $i => $c)
                    @php foreach ($t as $k => $v) { $t[$k] += $c[$k]; } @endphp
                    <tr>
                        <td class="c">{{ $i + 1 }}</td><td>{{ $c['name'] }}</td><td>{{ $c['homeroom'] ?? '-' }}</td>
                        <td class="c">{{ $c['count'] }}</td><td class="c">{{ $c['hadir'] }}</td><td class="c">{{ $c['terlambat'] }}</td>
                        <td class="c">{{ $c['sakit'] }}</td><td class="c">{{ $c['izin'] }}</td><td class="c">{{ $c['alpa'] }}</td><td class="c">{{ $c['pct'] }}%</td>
                    </tr>
                @endforeach
                @php $slots = $report['school_days'] * $t['count']; @endphp
                <tr class="total">
                    <td colspan="3" class="c">TOTAL</td><td class="c">{{ $t['count'] }}</td><td class="c">{{ $t['hadir'] }}</td><td class="c">{{ $t['terlambat'] }}</td>
                    <td class="c">{{ $t['sakit'] }}</td><td class="c">{{ $t['izin'] }}</td><td class="c">{{ $t['alpa'] }}</td>
                    <td class="c">{{ $slots ? round(($t['hadir'] + $t['terlambat']) / $slots * 100) : 0 }}%</td>
                </tr>
            </tbody>
        </table>
    @else
        <h1>Rekap Absensi Gerbang</h1>
        <p class="sub">Kelas <b>{{ $sec['name'] }}</b>@if ($sec['homeroom']) · Wali kelas: {{ $sec['homeroom'] }}@endif</p>
        <p class="sub">Periode {{ $periode }} · {{ $report['school_days'] }} hari sekolah</p>
        <table class="data">
            <thead><tr><th style="width:24px">No</th><th>Nama Siswa</th><th>NISN</th><th>Hadir</th><th>Terlambat</th><th>Sakit</th><th>Izin</th><th>Alpa</th><th>% Hadir</th></tr></thead>
            <tbody>
                @forelse ($sec['students'] as $i => $s)
                    <tr>
                        <td class="c">{{ $i + 1 }}</td><td>{{ $s['name'] }}</td><td class="c">{{ $s['nisn'] ?? '-' }}</td>
                        <td class="c">{{ $s['hadir'] }}</td><td class="c">{{ $s['terlambat'] }}</td><td class="c">{{ $s['sakit'] }}</td>
                        <td class="c">{{ $s['izin'] }}</td><td class="c">{{ $s['alpa'] }}</td><td class="c">{{ $s['pct'] }}%</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="c" style="padding:16px;color:#6B7280">Tidak ada siswa di kelas ini.</td></tr>
                @endforelse
                @if ($sec['count'] > 0)
                    <tr class="total">
                        <td colspan="3" class="c">JUMLAH</td><td class="c">{{ $sec['hadir'] }}</td><td class="c">{{ $sec['terlambat'] }}</td>
                        <td class="c">{{ $sec['sakit'] }}</td><td class="c">{{ $sec['izin'] }}</td><td class="c">{{ $sec['alpa'] }}</td><td class="c">{{ $sec['pct'] }}%</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endif

    <p class="note">Hari sekolah = hari yang ada siswa tercatat hadir/terlambat di gerbang. Alpa = hari sekolah tanpa catatan hadir, sakit, atau izin.</p>

    <table class="ttd">
        <tr>
            <td style="width:55%;font-size:7pt;color:#6B7280;font-style:italic">Dicetak oleh {{ $printedBy }} pada {{ $printed }}</td>
            <td style="text-align:center;">
                {{ $brand['city'] !== '' ? $brand['city'].', ' : '' }}{{ $printed }}<br>
                Petugas Absensi Gerbang
                <br><br><br><br>
                <strong><u>{{ $officer !== '' ? $officer : '............................' }}</u></strong>
                @if ($officerNip !== '')<br>{{ $officerNip }}@endif
            </td>
        </tr>
    </table>

    @if (! $loop->last)<div class="pb"></div>@endif
@endforeach
</body>
</html>
