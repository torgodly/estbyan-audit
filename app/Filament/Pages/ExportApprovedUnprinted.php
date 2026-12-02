<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Support\ApprovedUnprintedEmployeesExport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * HR access to the approved-but-unprinted export. Smart Care users already
 * get the same export inside {@see ExportPrintedCards}.
 */
class ExportApprovedUnprinted extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationCircle;

    protected static ?string $navigationLabel = 'المقبولين غير المطبوعين';

    protected static ?string $title = 'المقبولين غير المطبوعين';

    protected static string|UnitEnum|null $navigationGroup = 'التسجيل الطبي';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'export-approved-unprinted';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isHr();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function exportApprovedUnprinted(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        return ApprovedUnprintedEmployeesExport::download();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('المقبولين غير المطبوعين')
                ->description('الموظفين الذين تم قبول طلباتهم ولم تُعلَّم بطاقاتهم كمطبوعة بعد.')
                ->icon(Heroicon::OutlinedExclamationCircle)
                ->footer([
                    Actions::make([
                        Action::make('exportApprovedUnprinted')
                            ->label('تصدير المقبولين غير المطبوعين')
                            ->icon(Heroicon::OutlinedArrowDownTray)
                            ->color('warning')
                            ->action('exportApprovedUnprinted'),
                    ])->key('approved-unprinted-actions'),
                ]),
        ]);
    }
}
