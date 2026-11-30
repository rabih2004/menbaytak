<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Str;

/** Resource names (sidebar, titles, breadcrumbs) pass through lang/{locale}.json. */
trait TranslatesModelLabels
{
    public static function getModelLabel(): string
    {
        return __(static::$modelLabel ?? Str::ucfirst(Str::lower(Str::headline(class_basename(static::getModel())))));
    }

    public static function getPluralModelLabel(): string
    {
        return __(static::$pluralModelLabel ?? Str::plural(static::$modelLabel ?? Str::ucfirst(Str::lower(Str::headline(class_basename(static::getModel()))))));
    }

    public static function getNavigationLabel(): string
    {
        return __(static::$navigationLabel ?? static::getPluralModelLabel());
    }
}
