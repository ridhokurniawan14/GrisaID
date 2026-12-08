@php
    $bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $tgl = fn (string $d): string => (int) substr($d, 8, 2).' '.$bulan[(int) substr($d, 5, 2) - 1].' '.substr($d, 0, 4);
    $pel = collect($records)->where('kind', 'pelanggaran');
    $pre = collect($records)->where('kind', 'prestasi');
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $letter->title }}</title>
<style>
    @page { margin: 30px 44px 40px 44px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #111827; line-height: 1.5; }
    .kop { width: 100%; border-bottom: 2.5px solid #111827; padding-bottom: 6px; margin-bottom: 12px; }
    .kop td { vertical-align: middle; }
    .logo { width: 56px; height: 56px; }
    .inst { font-size: 14pt; font-weight: bold; }
    .addr { font-size: 8pt; color: #4B5563; }
    h1 { font-size: 12.5pt; text-align: center; margin: 6px 0 0 0; text-transform: uppercase; text-decoration: underline; }
    .no { text-align: center; margin: 0 0 12px 0; font-size: 9.5pt; }
    table.id td { padding: 1px 4px 1px 0; vertical-align: top; }
    table.data { width: 100%; border-collapse: collapse; margin: 6px 0 10px 0; font-size: 9pt; }
    table.data th { background: #E5E7EB; border: 1px solid #6B7280; padding: 3px; }
    table.data td { border: 1px solid #9CA3AF; padding: 3px 4px; }
    .c { text-align: center; }
    tr { page-break-inside: avoid; }
    .sign { width: 100%; margin-top: 22px; page-break-inside: avoid; }
    .sign td { width: 33%; text-align: center; vertical-align: top; font-size: 9.5pt; }
    .ttd { height: 62px; }
</style>
</head>
<body>
<table class="kop">
    <tr>
        @if ($brand['logo'])<td style="width:66px;"><img class="logo" src="{{ $brand['logo'] }}" alt=""></td>@endif
        <td style="text-align:center;">
            <div class="inst">{{ $brand['name'] }}</div>
            @if ($brand['address'] !== '' || $brand['phone'] !== '')
                <div class="addr">{{ $brand['address'] }}@if ($brand['phone'] !== '') · Telp. {{ $brand['phone'] }}@endif</div>
            @endif
        </td>
    </tr>
</table>

<h1>{{ $letter->title }}</h1>
<p class="no">Nomor: {{ $letter->number }}</p>

<p>Yth. Orang tua / wali murid dari:</p>
<table class="id">
    <tr><td style="width:90px">Nama</td><td>: <b>{{ $student['name'] }}</b></td></tr>
    <tr><td>NISN</td><td>: {{ $student['nisn'] ?: '-' }}</td></tr>
    <tr><td>Kelas</td><td>: {{ $student['class'] }}</td></tr>
</table>

<p style="margin-top:10px; text-align:justify;">
    Berdasarkan catatan kesiswaan {{ $brand['name'] }}, siswa tersebut di atas telah mengumpulkan
    <b>{{ $letter->points_at_issue }} poin</b> pelanggaran tata tertib (batas {{ $letter->level_name }}: {{ $letter->level_min }} poin),
    sehingga dikenakan <b>{{ $letter->level_name }}</b>. Rincian catatan sebagai berikut:
</p>

<table class="data">
    <thead><tr><th style="width:22px">No</th><th style="width:78px">Tanggal</th><th>Pelanggaran</th><th style="width:40px">Poin</th></tr></thead>
    <tbody>
        @forelse ($pel as $i => $r)
            <tr><td class="c">{{ $loop->iteration }}</td><td class="c">{{ $tgl($r->occurred_on) }}</td><td>{{ $r->type_name }}@if ($r->note) — {{ $r->note }}@endif</td><td class="c">{{ $r->points }}</td></tr>
        @empty
            <tr><td colspan="4" class="c">—</td></tr>
        @endforelse
        @foreach ($pre as $r)
            <tr><td class="c">·</td><td class="c">{{ $tgl($r->occurred_on) }}</td><td>Prestasi: {{ $r->type_name }}</td><td class="c">-{{ $r->points }}</td></tr>
        @endforeach
    </tbody>
</table>

@if ($letter->note)<p><b>Keterangan:</b> {{ $letter->note }}</p>@endif

<p style="text-align:justify;">Demikian surat ini disampaikan. Mohon orang tua / wali murid dapat menghubungi pihak sekolah (Bimbingan Konseling) untuk pembinaan lebih lanjut. Atas perhatian dan kerja sama Bapak/Ibu, kami ucapkan terima kasih.</p>

<p style="text-align:right; margin-bottom:0;">Banyuwangi, {{ $tgl($letter->issued_on) }}</p>
<table class="sign">
    <tr>
        <td>Orang tua / wali murid<div class="ttd"></div>( ................................ )</td>
        <td>Guru BK<div class="ttd"></div><b>{{ $issuer }}</b></td>
        <td>Kepala Sekolah<div class="ttd"></div><b>{{ $principal ?: '................................' }}</b>@if ($principal_nip)<br>NIP. {{ $principal_nip }}@endif</td>
    </tr>
</table>
</body>
</html>
