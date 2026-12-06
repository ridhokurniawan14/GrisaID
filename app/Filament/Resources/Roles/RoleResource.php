<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\ManageRoles;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Spatie\Permission\Models\Role;

/** Peran & hak akses panel. Superadmin selalu punya semua hak akses. */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public static function getModelLabel(): string
    {
        return 'Peran';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Peran';
    }

    public static function getNavigationLabel(): string
    {
        return 'Peran';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Pengaturan';
    }

    public static function getNavigationSort(): ?int
    {
        return 20;
    }

    public static function roleLabel(string $name): string
    {
        return (string) (config('rbac.roles.'.$name)[0] ?? $name);
    }

    /** @return array<string, string> kode => "Kelompok — keterangan" */
    public static function permissionOptions(): array
    {
        $out = [];
        foreach ((array) config('rbac.permissions') as $key => [$group, $label]) {
            $out[$key] = $group.' — '.$label;
        }

        return $out;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Kode peran')->required()->maxLength(60)->alphaDash()
                ->disabled(fn (?Role $record): bool => $record && array_key_exists($record->name, (array) config('rbac.roles')))
                ->dehydrated()
                ->helperText('Huruf kecil dan garis bawah, mis. waka_sarpras. Peran bawaan tidak bisa diganti kodenya.')
                ->rules([fn (?Role $record): \Closure => function (string $attribute, $value, \Closure $fail) use ($record): void {
                    if (Role::query()->where('name', $value)->where('guard_name', 'web')->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                        $fail('Kode peran sudah dipakai.');
                    }
                }]),
            CheckboxList::make('permission_names')->label('Hak akses')->options(static::permissionOptions())->columns(1)->searchable()->bulkToggleable()
                ->helperText('Superadmin selalu memiliki semua hak akses (tidak perlu dicentang).'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->label('Peran')->state(fn (Role $r): string => static::roleLabel($r->name))->description(fn (Role $r): string => $r->name),
                TextColumn::make('perm_total')->label('Hak akses')->state(fn (Role $r): string => $r->name === config('rbac.superadmin') ? 'Semua' : (string) $r->permissions()->count()),
                TextColumn::make('users_count')->label('Pengguna')->state(fn (Role $r): int => $r->users()->count()),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data, Role $record): array => $data + ['permission_names' => $record->permissions->pluck('name')->all()])
                    ->using(function (Role $record, array $data): Role {
                        $record->update(['name' => $data['name']]);
                        $record->syncPermissions($record->name === config('rbac.superadmin') ? [] : ($data['permission_names'] ?? []));

                        return $record;
                    }),
                DeleteAction::make()->visible(fn (Role $r): bool => ! array_key_exists($r->name, (array) config('rbac.roles')))
                    ->before(function (DeleteAction $action, Role $record): void {
                        if ($record->users()->exists()) {
                            \Filament\Notifications\Notification::make()->danger()->title('Tidak bisa dihapus')->body('Peran ini masih dipakai pengguna.')->send();
                            $action->cancel();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRoles::route('/')];
    }
}
