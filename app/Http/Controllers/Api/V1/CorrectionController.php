<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DataCorrectionRequest;
use App\Models\Student;
use App\Models\User;
use App\Support\DataCorrectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Throwable;

/** Pengajuan perbaikan data milik siswa yang sedang masuk. */
class CorrectionController extends Controller
{
    private function student(Request $request): Student
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'student' && $user->student_id, 404);

        return Student::findOrFail($user->student_id);
    }

    public function index(Request $request): JsonResponse
    {
        $s = $this->student($request);

        $rows = DataCorrectionRequest::where('student_id', $s->id)->latest('id')->limit(30)->get()->map(fn ($r) => [
            'id' => $r->id,
            'field' => $r->field,
            'label' => DataCorrectionService::label($r->field),
            'current' => $r->current_value,
            'proposed' => $r->proposed_value,
            'status' => $r->status,
            'reject_reason' => $r->reject_reason,
            'created_at' => $r->created_at?->toIso8601String(),
            'reviewed_at' => $r->reviewed_at?->toIso8601String(),
        ]);

        $fields = collect(DataCorrectionService::FIELDS)->map(fn ($d, $k) => [
            'key' => $k, 'label' => $d[0], 'kind' => $d[1], 'current' => DataCorrectionService::currentValue($s, $k),
        ])->values();

        return response()->json(['data' => ['fields' => $fields, 'requests' => $rows]])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, DataCorrectionService $svc): JsonResponse
    {
        $request->validate([
            'field' => ['required', 'string', 'max:40'],
            'proposed_value' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:300'],
            'kk' => ['required', 'file', 'max:6144'],
        ]);
        $s = $this->student($request);
        $req = $svc->submit($s, (string) $request->input('field'), (string) $request->input('proposed_value'), $request->input('note'), $request->file('kk'));

        try {
            Notification::make()->title('Pengajuan perbaikan data baru')
                ->body($s->full_name.' — '.DataCorrectionService::label($req->field))
                ->icon('heroicon-o-pencil-square')->iconColor('warning')
                ->actions([Action::make('buka')->label('Buka')->url(url('/admin/data-correction-requests'))->markAsRead()])
                ->sendToDatabase(User::query()->where('account_type', 'staff')->get());
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json(['data' => ['id' => $req->id, 'status' => 'pending']], 201);
    }
}
