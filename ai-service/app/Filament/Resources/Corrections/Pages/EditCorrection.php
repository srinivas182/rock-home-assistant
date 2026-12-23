<?php

namespace App\Filament\Resources\Corrections\Pages;

use App\Filament\Resources\Corrections\CorrectionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCorrection extends EditRecord
{
    protected static string $resource = CorrectionResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
