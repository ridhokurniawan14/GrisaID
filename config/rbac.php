<?php

/**
 * Peran & hak akses panel GrisaID.
 *
 * - "permissions": kode => [kelompok, keterangan].
 * - "labels": label menu di sidebar => kode hak akses yang dibutuhkan. Menu yang tidak tercantum di sini hanya untuk Superadmin.
 * - "free": menu yang boleh dibuka siapa saja yang bisa masuk panel.
 * - "roles": peran bawaan => [label, hak akses awal]. Hak akses peran bisa diubah dari menu Peran; seeder tidak menimpa peran yang sudah ada.
 */
return [
    'superadmin' => 'superadmin',

    'free' => ['Dasbor'],

    'permissions' => [
        'master.students' => ['Data Master', 'Kelola data siswa'],
        'master.teachers' => ['Data Master', 'Kelola data guru'],
        'master.classes' => ['Data Master', 'Kelola kelas, wali kelas, jurusan, tahun ajaran'],
        'master.cards' => ['Data Master', 'Kelola template kartu pelajar'],
        'approvals.photos' => ['Persetujuan', 'Menyetujui foto profil'],
        'approvals.corrections' => ['Persetujuan', 'Menyetujui perbaikan data'],
        'data.quality' => ['Data Master', 'Melihat kualitas data'],
        'announcements.manage' => ['Informasi', 'Kelola pengumuman'],
        'gate.view' => ['Kehadiran', 'Melihat absensi gerbang & laporan'],
        'gate.manage' => ['Kehadiran', 'Kelola petugas gerbang'],
        'calendar.manage' => ['Akademik', 'Kelola kalender akademik'],
        'schedule.manage' => ['Akademik', 'Kelola semester, jam, mapel, beban, jadwal'],
        'journals.view' => ['Akademik', 'Melihat jurnal & pantauan jurnal guru'],
        'settings.school' => ['Pengaturan', 'Mengubah identitas sekolah'],
        'accounts.manage' => ['Pengaturan', 'Kelola akun login'],
        'roles.manage' => ['Pengaturan', 'Kelola peran & penugasan peran'],
        'activity.view' => ['Pengaturan', 'Melihat log aktivitas'],
        'reviews.manage' => ['Akademik', 'Kelola pertanyaan & periode ulasan guru'],
        'reviews.view' => ['Akademik', 'Melihat hasil ulasan semua guru'],
        'reports.handle' => ['Akademik', 'Kelola kategori laporan & laporan yang masuk'],
        'reports.view' => ['Akademik', 'Melihat laporan yang masuk'],
        'discipline.manage' => ['Akademik', 'Kelola disiplin siswa'],
        'discipline.view' => ['Akademik', 'Melihat data disiplin siswa']
    ],

    'labels' => [
        'Siswa' => 'master.students',
        'Guru' => 'master.teachers',
        'Kelas' => 'master.classes',
        'Wali Kelas' => 'master.classes',
        'Jurusan' => 'master.classes',
        'Tahun Ajaran' => 'master.classes',
        'Template Kartu' => 'master.cards',
        'Persetujuan Foto' => 'approvals.photos',
        'Perbaikan Data' => 'approvals.corrections',
        'Kualitas Data' => 'data.quality',
        'Pengumuman' => 'announcements.manage',
        'Absensi Gerbang' => 'gate.view',
        'Laporan Absensi' => 'gate.view',
        'Petugas Gerbang' => 'gate.manage',
        'Kalender Akademik' => 'calendar.manage',
        'Semester' => 'schedule.manage',
        'Jam Pelajaran' => 'schedule.manage',
        'Mata Pelajaran' => 'schedule.manage',
        'Kode & Ketersediaan Guru' => 'schedule.manage',
        'Beban Mengajar' => 'schedule.manage',
        'Pembuat Jadwal' => 'schedule.manage',
        'Jadwal Pelajaran' => 'schedule.manage',
        'Jurnal Guru' => 'journals.view',
        'Pantauan Jurnal' => 'journals.view',
        'Identitas Sekolah' => 'settings.school',
        'Akun Login' => 'accounts.manage',
        'Log Aktivitas' => 'activity.view',
        'Peran' => 'roles.manage',
        'Penugasan Peran' => 'roles.manage',
        'Pertanyaan Ulasan Guru' => 'reviews.manage',
        'Periode Ulasan Guru' => 'reviews.manage',
        'Pengecualian Jurnal' => 'schedule.manage',
        'Rekap Ketidakhadiran Mapel' => 'journals.view',
        'Penugasan Piket' => 'gate.manage',
        'Kategori Laporan' => 'reports.handle',
        'Jenis Poin' => 'discipline.manage',
        'Tingkat SP' => 'discipline.manage'
    ],

    'roles' => [
        'superadmin' => ['Super Admin', []],
        'kepala_sekolah' => ['Kepala Sekolah', ['gate.view', 'journals.view', 'data.quality', 'announcements.manage']],
        'waka_kurikulum' => ['Waka Kurikulum', ['calendar.manage', 'schedule.manage', 'journals.view', 'announcements.manage']],
        'waka_kesiswaan' => ['Waka Kesiswaan', ['gate.view', 'gate.manage', 'approvals.photos', 'approvals.corrections', 'announcements.manage']],
        'waka_humas' => ['Waka Humas', ['announcements.manage', 'settings.school']],
        'waka_sarpras' => ['Waka Sarpras', []],
        'guru_bk' => ['Guru BK', ['gate.view']],
        'tu' => ['Tata Usaha', ['master.students', 'master.teachers', 'master.classes', 'master.cards', 'approvals.corrections', 'data.quality']],
        'guru' => ['Guru', []],
    ],
];
