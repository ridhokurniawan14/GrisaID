@php
    $bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $tgl = fn (string $d): string => (int) substr($d, 8, 2).' '.$bulan[(int) substr($d, 5, 2) - 1].' '.substr($d, 0, 4);
    $short = fn (string $d): string => substr($d, 8, 2).'/'.substr($d, 5, 2).'/'.substr($d, 0, 4);
    $periode = $from === $to ? $tgl($from) : $tgl($from).' s/d '.$tgl($to);
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Jurnal Mengajar</title>
<style>
    @page { margin: 26px 32px 44px 32px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; color: #111827; }
    .kop { width: 100%; border-bottom: 2.5px solid #111827; padding-bottom: 6px; margin-bottom: 8px; }
    .kop td { vertical-align: middle; }
    .logo { width: 50px; height: 50px; }
    .inst { font-size: 14pt; font-weight: bold; }
    .addr { font-size: 8pt; color: #4B5563; }
    h1 { font-size: 12pt; margin: 4px 0 2px 0; text-align: center; text-transform: uppercase; }
    .sub { font-size: 8.5pt; text-align: center; margin: 0; }
    table.meta { margin: 8px 0 4px 0; font-size: 9pt; }
    table.meta td { padding: 1px 6px 1px 0; }
    table.data { width: 100%; border-collapse: collapse; margin-top: 6px; }
    table.data th { background: #E5E7EB; padding: 5px 4px; border: 1px solid #6B7280; text-align: center; }
    table.data td { padding: 3.5px 4px; border: 1px solid #9CA3AF; vertical-align: top; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    .c { text-align: center; }
    .ttd { width: 100%; margin-top: 22px; page-break-inside: avoid; }
    .ttd td { vertical-align: top; text-align: center; width: 50%; }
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
<h1>Jurnal Mengajar Guru</h1>
<p class="sub">Periode {{ $periode }}</p>
<table class="meta">
    <tr><td>Nama guru</td><td>: {{ $teacher->full_name }}</td></tr>
    <tr><td>Jumlah pertemuan</td><td>: {{ $rows->count() }}</td></tr>
</table>

<table class="data">
    <thead>
        <tr><th style="width:24px">No</th><th style="width:62px">Tanggal</th><th style="width:34px">Jam</th><th style="width:70px">Kelas</th><th style="width:110px">Mata pelajaran</th><th>Materi / kegiatan</th><th style="width:170px">Siswa tidak hadir</th></tr>
    </thead>
    <tbody>
        @foreach ($rows as $i => $r)
            <tr>
                <td class="c">{{ $i + 1 }}</td>
                <td class="c">{{ $short($r->date->toDateString()) }}</td>
                <td class="c">{{ $r->jam_from === $r->jam_to ? $r->jam_from : $r->jam_from.'–'.$r->jam_to }}</td>
                <td>{{ $r->classroom?->name }}</td>
                <td>{{ $r->subject?->name }}</td>
                <td>{{ $r->topic }}@if ($r->notes)<br><i style="color:#4B5563">{{ $r->notes }}</i>@endif</td>
                <td>{{ $r->absences->map(fn ($a) => ($a->student?->full_name ?? '?').' ('.strtoupper(substr($a->status, 0, 1)).')')->implode(', ') ?: '—' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<p style="font-size:7pt;color:#6B7280;margin-top:4px;font-style:italic">S = sakit · I = izin · A = alpa</p>

<table class="ttd">
    <tr>
        <td>
            Mengetahui,<br>Kepala Sekolah<br><br><br><br>
            <b><u>{{ $principal !== '' ? $principal : '………………………………' }}</u></b>@if ($principalNip !== '')<br>{{ $principalNip }}@endif
        </td>
        <td>
            {{ $brand['city'] !== '' ? $brand['city'].', ' : '' }}{{ $tgl(now()->toDateString()) }}<br>Guru Mata Pelajaran<br><br><br><br>
            <b><u>{{ $teacher->full_name }}</u></b>@if ($teacherNip !== '')<br>{{ $teacherNip }}@endif
        </td>
    </tr>
</table>
</body>
</html>
