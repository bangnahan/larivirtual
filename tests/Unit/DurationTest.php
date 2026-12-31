<?php

namespace Tests\Unit;

use App\Support\Duration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DurationTest extends TestCase
{
    #[DataProvider('durations')]
    public function test_it_formats_seconds_without_wrapping_after_24_hours(int|string|null $seconds, string $expected): void
    {
        $this->assertSame($expected, Duration::format($seconds));
    }

    public static function durations(): array
    {
        return [
            'kosong' => [null, '00:00:00'],
            'di bawah satu jam' => ['1500', '00:25:00'],
            'tepat sebelum 24 jam' => [86399, '23:59:59'],
            'tepat 24 jam' => [86400, '24:00:00'],
            '30 jam' => [108000, '30:00:00'],
            'di atas 100 jam' => [363661, '101:01:01'],
        ];
    }
}
