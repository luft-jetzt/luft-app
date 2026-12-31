<?php declare(strict_types=1);

namespace App\Tests\Air\Silvester;

use App\Air\Silvester\SilvesterStatistics;
use PHPUnit\Framework\TestCase;

class SilvesterStatisticsTest extends TestCase
{
    public function testMedianOfOddCountIsMiddleValue(): void
    {
        $this->assertSame(7.0, SilvesterStatistics::median([100, 7, 1]));
    }

    public function testMedianOfEvenCountIsMeanOfBothMiddleValues(): void
    {
        $this->assertSame(68.5, SilvesterStatistics::median([1000, 69, 68, 2]));
    }

    public function testEmptyListHasNoStatistics(): void
    {
        $this->assertNull(SilvesterStatistics::median([]));
        $this->assertNull(SilvesterStatistics::percentile([], 90));
    }

    public function testPercentileIsMeasuredValue(): void
    {
        $this->assertSame(9.0, SilvesterStatistics::percentile([10, 9, 8, 7, 6, 5, 4, 3, 2, 1], 90));
        $this->assertSame(5.0, SilvesterStatistics::percentile([5], 90));
    }
}
