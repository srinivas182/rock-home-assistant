<?php

namespace App\Filament\Resources\Corrections\Pages;

use App\Filament\Resources\Corrections\CorrectionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCorrection extends CreateRecord
{
    protected static string $resource = CorrectionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return \App\Filament\Resources\Corrections\CorrectionResource::mutateCreate($data);
    }
}
