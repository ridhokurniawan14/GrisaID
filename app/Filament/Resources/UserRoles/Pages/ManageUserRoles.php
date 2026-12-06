<?php

namespace App\Filament\Resources\UserRoles\Pages;

use App\Filament\Resources\UserRoles\UserRoleResource;
use Filament\Resources\Pages\ManageRecords;

class ManageUserRoles extends ManageRecords
{
    protected static string $resource = UserRoleResource::class;
}
