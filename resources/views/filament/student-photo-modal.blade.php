@if ($record->path !== '' && \App\Support\StudentPhotoService::disk()->exists($record->path))
    <div style="display:flex;justify-content:center">
        <img src="{{ route('staff.student-photo', $record) }}" alt="Foto {{ $record->student?->full_name }}" style="max-height:70vh;width:auto;max-width:100%;border-radius:12px;object-fit:contain">
    </div>
@else
    <p style="text-align:center">Berkas foto sudah dihapus.</p>
@endif
