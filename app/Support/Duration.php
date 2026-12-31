<?php

namespace App\Support;

class Duration
{
    /**
     * Format detik menjadi JJ:MM:DD tanpa kembali ke nol setelah 24 jam (30 jam menjadi 30:00:00).
     */
    public static function format(int|float|string|null $seconds): string
    {
        $seconds = max(0, (int) $seconds);

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
    }
}
