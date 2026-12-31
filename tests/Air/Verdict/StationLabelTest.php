<?php declare(strict_types=1);

namespace App\Tests\Air\Verdict;

use App\Air\Verdict\StationLabel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StationLabelTest extends TestCase
{
    #[DataProvider('names')]
    public function testName(string $expected, ?string $title, string $stationCode, ?string $provider): void
    {
        $this->assertSame($expected, StationLabel::nameFor($title, $stationCode, $provider));
    }

    /** @return iterable<string, array{string, ?string, string, ?string}> */
    public static function names(): iterable
    {
        yield 'Sensor ohne Titel' => ['Bürgersensor 1948', null, 'LFTDTN1948', 'ld'];
        yield 'Sensor mit leerem Titel' => ['Bürgersensor 1948', ' ', 'LFTDTN1948', 'ld'];
        yield 'Sensor mit Titel' => ['Schulhof Nord', 'Schulhof Nord', 'LFTDTN1948', 'ld'];
        yield 'Sensor ohne Ziffern' => ['Bürgersensor LFTDTN', null, 'LFTDTN', 'ld'];
        yield 'amtlich ohne Titel' => ['Messstation DENI063', null, 'DENI063', 'uba_de'];
        yield 'amtlich mit Titel' => ['Messstation Altes Land', 'Messstation Altes Land', 'DENI063', 'uba_de'];
    }
}
