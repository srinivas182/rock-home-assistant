<?php

namespace App\Filament\Resources\AuditLog\Pages;

use App\Filament\Resources\AuditLog\ToolCallResource;
use Filament\Resources\Pages\ListRecords;

class ListToolCalls extends ListRecords
{
    protected static string $resource = ToolCallResource::class;

    public function getSubheading(): ?string
    {
        return 'Every tool and query the assistant ran, including requests it declined.';
    }
}
