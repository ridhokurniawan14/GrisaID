<?php

namespace App\Filament\Resources\GateOfficers\Pages;

use App\Filament\Resources\GateOfficers\GateOfficerResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateGateOfficer extends CreateRecord
{
    protected static string $resource = GateOfficerResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $user = new (static::getModel());
        $user->forceFill($data + ['account_type' => 'gate', 'must_change_password' => true])->save();

        return $user;
    }
}
