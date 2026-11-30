<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Latitude/longitude inputs plus a paste box: staff paste a Google Maps link or "33.89, 35.50"
 * (WhatsApp location shares work too) and the coordinates are filled in.
 */
final class MapPin
{
    public static function make(bool $required = true): Grid
    {
        return Grid::make(3)->columnSpanFull()->schema([
            TextInput::make('map_link')
                ->label('Paste a Google Maps link or coordinates')
                ->placeholder('https://maps.google.com/?q=33.8938,35.5018')
                ->dehydrated(false)
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, Set $set) {
                    if ($point = self::parse($state)) {
                        $set('lat', $point[0]);
                        $set('lng', $point[1]);
                    }
                }),
            TextInput::make('lat')->label('Latitude')->numeric()->required($required)->rules(['between:-90,90']),
            TextInput::make('lng')->label('Longitude')->numeric()->required($required)->rules(['between:-180,180']),
        ]);
    }

    /** @return array{0: float, 1: float}|null */
    public static function parse(?string $text): ?array
    {
        $text = urldecode((string) $text);

        // "@33.89,35.50" (map URLs), "q=33.89,35.50" / "ll=" (share links), or plain "33.89, 35.50"
        if (preg_match('/(?:@|[?&](?:q|ll|query|destination)=)?(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/', $text, $m)) {
            [$lat, $lng] = [(float) $m[1], (float) $m[2]];

            if (abs($lat) <= 90 && abs($lng) <= 180) {
                return [round($lat, 7), round($lng, 7)];
            }
        }

        return null;
    }
}
