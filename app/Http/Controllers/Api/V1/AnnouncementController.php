<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pengumuman yang tayang dan sesuai sasaran akun yang sedang masuk. */
class AnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user, 401);

        $rows = Announcement::query()->live()->visibleTo($user)
            ->orderByDesc('is_pinned')->orderByRaw('coalesce(publish_at, created_at) desc')
            ->limit(30)->get()
            ->map(fn (Announcement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'body' => $a->body,
                'pinned' => $a->is_pinned,
                'published_at' => ($a->publish_at ?? $a->created_at)?->toIso8601String(),
                'attachment' => $a->attachment_path ? ['name' => $a->attachment_name ?: basename($a->attachment_path)] : null,
            ]);

        return response()->json(['data' => $rows])->header('Cache-Control', 'no-store, private');
    }

    public function attachment(Request $request, int $id): StreamedResponse
    {
        $user = $request->user('api');
        abort_unless($user, 401);

        $a = Announcement::query()->live()->visibleTo($user)->findOrFail($id);
        abort_unless($a->attachment_path && Storage::disk('local')->exists($a->attachment_path), 404);

        return Storage::disk('local')->download($a->attachment_path, $a->attachment_name ?: basename($a->attachment_path), ['Cache-Control' => 'private, no-store']);
    }
}
