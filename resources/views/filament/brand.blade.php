@php
    try {
        $brandLogoPath = \App\Models\SchoolSetting::current()->logo_path;
        $brandLogoUrl = $brandLogoPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($brandLogoPath)
            ? '/storage/'.ltrim($brandLogoPath, '/')
            : null;
    } catch (\Throwable) {
        $brandLogoUrl = null;
    }
@endphp
<div style="display: flex; align-items: center; gap: 0.6rem;">
    @if ($brandLogoUrl)
        <img src="{{ $brandLogoUrl }}" alt="" style="height: 2.25rem; width: auto;">
    @endif
    <span x-show="$store.sidebar.isOpen" style="font-weight: 700; font-size: 1.25rem; line-height: 1;">GrisaID</span>
</div>
