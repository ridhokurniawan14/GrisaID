<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentPhoto;
use App\Models\User;
use App\Support\StudentPhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Foto profil milik siswa yang sedang masuk. Id siswa selalu dari token. */
class PhotoController extends Controller
{
    private function student(Request $request): Student
    {
        $user = $request->user();
        abort_unless($user && $user->account_type === 'student' && $user->student_id, 404);

        return Student::findOrFail($user->student_id);
    }

    public function show(Request $request): JsonResponse
    {
        $s = $this->student($request);
        $approved = StudentPhoto::where('student_id', $s->id)->where('status', 'approved')->latest('id')->first();
        $pending = StudentPhoto::where('student_id', $s->id)->where('status', 'pending')->latest('id')->first();
        $rejected = ! $pending ? StudentPhoto::where('student_id', $s->id)->where('status', 'rejected')->latest('id')->first() : null;
        // Penolakan hanya ditampilkan bila lebih baru dari foto yang disetujui.
        if ($rejected && $approved && $rejected->reviewed_at && $approved->reviewed_at && $rejected->reviewed_at->lte($approved->reviewed_at)) {
            $rejected = null;
        }

        return response()->json(['data' => [
            'approved' => (bool) $approved,
            'approved_at' => $approved?->reviewed_at?->toIso8601String(),
            'pending' => (bool) $pending,
            'pending_at' => $pending?->uploaded_at?->toIso8601String(),
            'rejected' => $rejected ? ['reason' => $rejected->rejected_reason, 'at' => $rejected->reviewed_at?->toIso8601String()] : null,
        ]])->header('Cache-Control', 'no-store, private');
    }

    public function file(Request $request): StreamedResponse
    {
        $s = $this->student($request);
        $status = $request->query('v') === 'pending' ? 'pending' : 'approved';
        $p = StudentPhoto::where('student_id', $s->id)->where('status', $status)->latest('id')->first();
        abort_unless($p && StudentPhotoService::disk()->exists($p->path), 404);

        return StudentPhotoService::disk()->response($p->path, null, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-store, private',
        ]);
    }

    public function store(Request $request, StudentPhotoService $svc): JsonResponse
    {
        $request->validate(['photo' => ['required', 'file', 'max:6144']]);
        $s = $this->student($request);
        $photo = $svc->submit($s, $request->file('photo'));

        try {
            $staff = User::query()->where('account_type', 'staff')->get();
            Notification::make()->title('Foto profil baru menunggu persetujuan')->body($s->full_name)
                ->icon('heroicon-o-camera')->iconColor('warning')
                ->actions([Action::make('buka')->label('Buka')->url(url('/admin/student-photos'))->markAsRead()])
                ->sendToDatabase($staff);
        } catch (Throwable $e) {
            report($e); // notifikasi gagal tidak boleh menggagalkan unggah
        }

        return response()->json(['data' => ['pending' => true]], 201);
    }
}
