<?php

namespace App\Filament\Resources\GateAttendances\Pages;

use App\Filament\Resources\GateAttendances\GateAttendanceResource;
use App\Models\GateAttendance;
use App\Filament\Pages\GateReport;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;

class ListGateAttendances extends ListRecords
{
    protected static string $resource = GateAttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('laporan')->label('Laporan & Cetak PDF')->icon('heroicon-o-printer')->color('gray')->url(fn(): string => GateReport::getUrl()),
        ];
    }

    public function getSubheading(): ?string
    {
        try {
            $today = now()->toDateString();
            $hadir = GateAttendance::whereDate('date', $today)->where('status', 'hadir')->count();
            $terlambat = GateAttendance::whereDate('date', $today)->where('status', 'terlambat')->count();
            $total = DB::table('student_enrollments as e')->join('academic_years as y', 'y.id', '=', 'e.academic_year_id')
                ->where('y.is_active', true)->distinct()->count('e.student_id');

            return "Hari ini: {$hadir} hadir · {$terlambat} terlambat · " . max(0, $total - $hadir - $terlambat) . ' belum absen (dari ' . $total . ' siswa).';
        } catch (\Throwable) {
            return null;
        }
    }
}
