<?php

namespace App\Filament\Resources\Corrections\Pages;

use App\Filament\Resources\Corrections\CorrectionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCorrections extends ListRecords
{
    protected static string $resource = CorrectionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
