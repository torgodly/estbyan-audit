<?php

namespace App\Filament\Resources\FamilyMemberAdditions;

use App\Filament\Resources\FamilyMemberAdditions\Pages\ListFamilyMemberAdditions;
use App\Filament\Resources\FamilyMemberAdditions\Tables\FamilyMemberAdditionsTable;
use App\Models\FamilyMemberAddition;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Family members added by approved employees, reviewed one by one.
 */
class FamilyMemberAdditionResource extends Resource
{
    protected static ?string $model = FamilyMemberAddition::class;

    protected static ?string $slug = 'family-additions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected static ?string $navigationLabel = 'إضافات أفراد العائلة';

    protected static ?string $modelLabel = 'فرد مضاف';

    protected static ?string $pluralModelLabel = 'إضافات أفراد العائلة';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['medicalRegistration', 'reviewer']);
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = FamilyMemberAddition::query()->pending()->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function table(Table $table): Table
    {
        return FamilyMemberAdditionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFamilyMemberAdditions::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return Auth::user() instanceof User;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
