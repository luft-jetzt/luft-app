<?php declare(strict_types=1);

namespace App\Tests\Air\Silvester;

use App\Air\Silvester\SilvesterStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SilvesterStatementTest extends TestCase
{
    #[DataProvider('factorProvider')]
    public function testFactorIsWordedFromData(float $before, float $after, string $expected): void
    {
        $night = SilvesterNightBuilder::build(2026, medians: [-1 => $before, 0 => $after]);

        $this->assertSame(
            sprintf('In der ersten Stunde des Jahres 2027 war %s Feinstaub in der Luft wie in der Stunde davor.', $expected),
            (new SilvesterStatement())->describe($night),
        );
    }

    public static function factorProvider(): array
    {
        return [
            [15, 71, 'fast fünfmal so viel'],
            [10, 50, 'etwa fünfmal so viel'],
            [10, 49.7, 'etwa fünfmal so viel'],
            [10, 42, 'gut viermal so viel'],
            [10, 45, 'etwa 4,5-mal so viel'],
            [10, 14, 'etwa 1,4-mal so viel'],
            [10, 10, 'etwa genauso viel'],
            [10, 6, 'nicht so viel'],
            [10, 200, 'etwa 20-mal so viel'],
        ];
    }

    public function testZeroBeforeMidnightGivesNoFactor(): void
    {
        $night = SilvesterNightBuilder::build(2026, medians: [-1 => 0.0]);

        $this->assertSame('In der ersten Stunde des Jahres 2027 lag der mittlere Feinstaubwert bei 71 µg/m³.', (new SilvesterStatement())->describe($night));
    }
}
