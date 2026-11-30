<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Field;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Arabic + English inputs for a spatie/laravel-translatable attribute.
 * Arabic is required (Arabic-first); English is optional.
 */
final class Translatable
{
    /**
     * @param  'text'|'textarea'|'rich'  $type
     */
    public static function make(string $attribute, ?string $label = null, string $type = 'text', bool $required = true, int $maxLength = 255): Grid
    {
        $label ??= __("admin.fields.{$attribute}");

        $field = fn (string $locale): Field => (match ($type) {
            'textarea' => Textarea::make("{$attribute}.{$locale}")->rows(3),
            'rich' => RichEditor::make("{$attribute}.{$locale}"),
            default => TextInput::make("{$attribute}.{$locale}")->maxLength($maxLength),
        })
            ->label($label.' · '.($locale === 'ar' ? 'العربية' : 'English'))
            ->extraInputAttributes(['dir' => $locale === 'ar' ? 'rtl' : 'ltr'])
            ->formatStateUsing(fn (?Model $record) => $record?->getTranslation($attribute, $locale, false) ?: null)
            ->required($locale === 'ar' && $required);

        return Grid::make($type === 'rich' ? 1 : 2)
            ->schema([$field('ar'), $field('en')])
            ->columnSpanFull();
    }

    /** Search a translatable JSON column in both languages. */
    public static function search(string $column): \Closure
    {
        return fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
            ->where("{$column}->ar", 'like', "%{$search}%")
            ->orWhere("{$column}->en", 'like', "%{$search}%"));
    }
}
