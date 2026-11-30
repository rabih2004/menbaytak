<?php

namespace App\Enums\Concerns;

use Illuminate\Support\Str;

/**
 * Shared helpers for backed enums: translated labels from lang/{locale}/enums.php
 * and option arrays for selects and API metadata.
 */
trait EnumHelpers
{
    public function getLabel(): string
    {
        $key = 'enums.'.Str::snake(class_basename(static::class)).'.'.$this->value;

        return __($key);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->all();
    }

    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->getLabel(),
        ];
    }
}
