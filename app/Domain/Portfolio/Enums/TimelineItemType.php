<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Enums;

enum TimelineItemType: string
{
    case Education = 'education';
    case Experience = 'experience';
    case Achievement = 'achievement';

    public function label(): string
    {
        return __('admin.profile_settings.timeline_types.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Education->value => self::Education->label(),
            self::Experience->value => self::Experience->label(),
            self::Achievement->value => self::Achievement->label(),
        ];
    }
}
