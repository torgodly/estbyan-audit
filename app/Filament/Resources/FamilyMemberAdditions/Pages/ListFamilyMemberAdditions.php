<?php

namespace App\Filament\Resources\FamilyMemberAdditions\Pages;

use App\Filament\Resources\FamilyMemberAdditions\FamilyMemberAdditionResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListFamilyMemberAdditions extends ListRecords
{
    protected static string $resource = FamilyMemberAdditionResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return 'أفراد عائلة أضافهم موظفون طلباتهم معتمدة. يُعتمد كل فرد على حدة دون المساس بطلب الموظف.';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
