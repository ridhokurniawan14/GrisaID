<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Kalender akademik untuk semua akun (hanya baca). GET /me/calendar?from=&to= atau ?upcoming=1 */
class CalendarController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'upcoming' => ['nullable', 'boolean']]);

        $q = AcademicEvent::query();

        if ($request->boolean('upcoming')) {
            $today = now()->toDateString();
            $q->whereDate('end_date', '>=', $today)->whereDate('start_date', '<=', now()->addDays(60)->toDateString())->orderBy('start_date')->limit(6);
        } else {
            $from = $request->filled('from') ? \Carbon\Carbon::parse($request->query('from')) : now()->startOfMonth();
            $to = $request->filled('to') ? \Carbon\Carbon::parse($request->query('to')) : $from->copy()->endOfMonth();
            abort_if($from->diffInDays($to) > 400, 422, 'Rentang terlalu panjang.');
            $q->whereDate('end_date', '>=', $from->toDateString())->whereDate('start_date', '<=', $to->toDateString())->orderBy('start_date')->orderBy('id');
        }

        return response()->json(['data' => $q->get()->map(fn (AcademicEvent $e) => [
            'id' => $e->id,
            'title' => $e->title,
            'type' => $e->type,
            'type_label' => $e->typeInfo()['label'],
            'color' => $e->typeInfo()['color'],
            'start' => $e->start_date->toDateString(),
            'end' => $e->end_date->toDateString(),
            'is_holiday' => $e->is_holiday,
            'description' => $e->description,
        ])->values()])->header('Cache-Control', 'no-store, private');
    }
}
