<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Auth\MultiFactor\App\AppAuthentication;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(\App\Filament\Pages\EditProfile::class)
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ])
            ->colors([
                'primary' => Color::Amber,
            ])
            ->favicon(function (): ?string {
                try {
                    $path = \App\Models\SchoolSetting::current()->logo_path;

                    return $path && \Illuminate\Support\Facades\Storage::disk('public')->exists($path)
                        ? '/storage/' . ltrim($path, '/')
                        : null;
                } catch (\Throwable) {
                    return null;
                }
            })
            ->databaseNotifications()
            ->brandLogo(fn() => view('filament.brand'))
            ->brandLogoHeight('2.5rem')
            ->sidebarCollapsibleOnDesktop()
            ->globalSearch(\App\Support\Search\SchoolSearchProvider::class)
            ->navigation(function (NavigationBuilder $builder) use ($panel): NavigationBuilder {
                // Urutan grup & menu ditulis eksplisit berdasarkan LABEL menu. Menu yang tidak tercantum
                // tidak hilang: ditaruh di grup "Lainnya" paling bawah.
                $layout = [
                    'Data Master' => ['Siswa', 'Guru', 'Kelas', 'Wali Kelas', 'Jurusan', 'Tahun Ajaran', 'Persetujuan Foto', 'Template Kartu', 'Perbaikan Data', 'Kualitas Data'],
                    'Akademik' => [
                        'Kalender Akademik',
                        'Semester',
                        'Jam Pelajaran',
                        'Mata Pelajaran',
                        'Kode & Ketersediaan Guru',
                        'Beban Mengajar',
                        'Pembuat Jadwal',
                        'Jadwal Pelajaran',
                        'Jurnal Guru',
                        'Pantauan Jurnal',
                        'Pengecualian Jurnal',
                        'Rekap Ketidakhadiran Mapel',
                        'Pertanyaan Ulasan Guru',
                        'Periode Ulasan Guru',
                        'Kategori Laporan',
                        'Jenis Poin',
                        'Tingkat SP'
                    ],
                    'Informasi' => ['Pengumuman'],
                    'Kehadiran' => ['Absensi Gerbang', 'Petugas Gerbang', 'Penugasan Piket', 'Laporan Absensi'],
                    'Pengaturan' => ['Identitas Sekolah', 'Akun Login', 'Peran', 'Penugasan Peran', 'Log Aktivitas', 'Cadangan Data'],
                ];

                $all = collect([...$panel->getResources(), ...$panel->getPages()])
                    ->filter(fn(string $c): bool => ! method_exists($c, 'shouldRegisterNavigation') || $c::shouldRegisterNavigation())
                    ->flatMap(fn(string $c): array => $c::getNavigationItems())
                    ->filter(fn($item): bool => $item->isVisible())
                    ->filter(fn($item): bool => \App\Support\Rbac::allowsLabel(auth()->user(), (string) $item->getLabel()))
                    ->keyBy(fn($item): string => (string) $item->getLabel());

                $used = [];
                $groups = [];

                foreach ($layout as $title => $labels) {
                    $items = [];
                    foreach ($labels as $label) {
                        if ($all->has($label)) {
                            $items[] = $all->get($label)->group(null);
                            $used[] = $label;
                        }
                    }
                    if ($items !== []) {
                        $groups[] = NavigationGroup::make($title)->items($items);
                    }
                }

                $rest = $all->reject(fn($item, string $label): bool => in_array($label, $used, true));

                // Dasbor (dan menu tanpa daftar) paling atas; sisanya yang tak dikenal di grup "Lainnya".
                $top = $rest->filter(fn($i): bool => $i->getLabel() === 'Dasbor')->values()->all();
                $others = $rest->reject(fn($i): bool => $i->getLabel() === 'Dasbor')->values()->all();

                $builder->items($top);

                if ($others !== []) {
                    $groups[] = NavigationGroup::make('Lainnya')->items($others);
                }

                return $builder->groups($groups);
            })

            ->renderHook(\Filament\View\PanelsRenderHook::SIDEBAR_NAV_START, fn(): string => view('filament.menu-search')->render())
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])

            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                \App\Http\Middleware\PanelPermission::class,
            ]);
    }
}
