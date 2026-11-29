@php($r = $getRecord())
@if ($r->path !== '' && \App\Support\StudentPhotoService::disk()->exists($r->path))
    <img src="{{ route('staff.student-photo', $r) }}" alt="" style="height:80px;width:60px;object-fit:cover;border-radius:8px;cursor:zoom-in" loading="lazy">
@else
    <span style="font-size:12px;color:#9ca3af">—</span>
@endif
