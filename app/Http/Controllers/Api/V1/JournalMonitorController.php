<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Semester;
use App\Support\JournalMonitor;
use App\Support\Rbac;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pantauan jurnal guru untuk GrisaKAD (Kepala Sekolah / Waka Kurikulum): hak akses `journals.view`. */
class JournalMonitorController extends Controller
{
    /** GET /me/journal/monitor?from=&to= — bawaan 7 hari terakhir, maksimal 31 hari. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && Rbac::can($user, 'journals.view'), 403, 'Tidak punya hak akses.');

        $sem = Semester::current();
        $today = now('Asia/Jakarta')->startOfDay();
        $valid = fn (?string $d): bool => (bool) $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;

        $to = $valid($request->query('to')) ? Carbon::parse($request->query('to'), 'Asia/Jakarta')->startOfDay() : $today;
        $from = $valid($request->query('from')) ? Carbon::parse($request->query('from'), 'Asia/Jakarta')->startOfDay() : $to->copy()->subDays(6);
        $to = $to->min($today);
        $from = $from->max($to->copy()->subDays(30));

        if (! $sem) {
            return response()->json(['data' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'total' => 0, 'filled' => 0, 'days' => 0, 'rows' => []]]);
        }

        $r = JournalMonitor::build($sem, $from->toDateString(), $to->toDateString());

        return response()->json(['data' => $r + ['from' => $from->toDateString(), 'to' => $to->toDateString()]]);
    }
}
