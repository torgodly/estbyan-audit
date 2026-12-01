<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum FamilyMemberAdditionStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'لم يُرسَل بعد',
            self::Pending => 'بانتظار المراجعة',
            self::Approved => 'مقبول',
            self::Declined => 'مرفوض',
        };
    }

    public function label(): string
    {
        return $this->getLabel();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Pending => 'info',
            self::Approved => 'success',
            self::Declined => 'danger',
        };
    }

    /**
     * The employee may still change or remove the addition.
     */
    public function isEditableByEmployee(): bool
    {
        return in_array($this, [self::Draft, self::Declined], true);
    }
}
