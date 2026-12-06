<?php

namespace App\Filament\Resources\UserRoles;

use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\UserRoles\Pages\ManageUserRoles;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

/** Menugaskan peran ke akun staf dan guru (mis. Waka Kurikulum, Guru BK). */
class UserRoleResource extends Resource
{
    protected static ?string $model = User::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    public static function getModelLabel(): string
    {
        return 'Penugasan peran';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Penugasan Peran';
    }

    public static function getNavigationLabel(): string
    {
        return 'Penugasan Peran';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Pengaturan';
    }

    public static function getNavigationSort(): ?int
    {
        return 21;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('account_type', ['staff', 'teacher'])->with('roles');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('role_names')->label('Peran')->multiple()->searchable()
                ->options(fn (): array => Role::query()->where('guard_name', 'web')->orderBy('name')->get()->mapWithKeys(fn (Role $r) => [$r->name => RoleResource::roleLabel($r->name)])->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('account_type')->label('Jenis akun')->badge()->formatStateUsing(fn (string $state): string => $state === 'staff' ? 'Staf (panel)' : 'Guru'),
                TextColumn::make('email')->label('Email / username')->state(fn (User $u): string => (string) ($u->email ?: $u->username))->searchable(['email', 'username']),
                TextColumn::make('roles_label')->label('Peran')->badge()->state(fn (User $u): array => $u->roles->map(fn ($r) => RoleResource::roleLabel($r->name))->values()->all()),
            ])
            ->filters([
                SelectFilter::make('account_type')->label('Jenis akun')->options(['staff' => 'Staf (panel)', 'teacher' => 'Guru']),
                SelectFilter::make('role')->label('Peran')->options(fn (): array => Role::query()->where('guard_name', 'web')->pluck('name', 'name')->map(fn ($n) => RoleResource::roleLabel($n))->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->whereHas('roles', fn ($r) => $r->where('name', $data['value'])) : $query),
            ])
            ->defaultSort('name')
            ->paginated([25, 50, 100])
            ->recordActions([
                EditAction::make()->label('Atur peran')->modalHeading(fn (User $record): string => 'Peran untuk '.$record->name)
                    ->mutateRecordDataUsing(fn (array $data, User $record): array => $data + ['role_names' => $record->roles->pluck('name')->all()])
                    ->using(function (User $record, array $data): User {
                        $new = array_values((array) ($data['role_names'] ?? []));
                        $super = (string) config('rbac.superadmin', 'superadmin');

                        // Jangan sampai satu-satunya Superadmin kehilangan perannya (panel terkunci).
                        if ($record->hasRole($super) && ! in_array($super, $new, true)
                            && User::query()->role($super)->whereKeyNot($record->getKey())->doesntExist()) {
                            Notification::make()->danger()->title('Tidak bisa dicabut')->body('Harus ada minimal satu Superadmin.')->send();

                            return $record;
                        }

                        $record->syncRoles($new);

                        return $record;
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUserRoles::route('/')];
    }
}
