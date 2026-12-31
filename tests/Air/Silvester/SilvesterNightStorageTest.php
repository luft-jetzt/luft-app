<?php declare(strict_types=1);

namespace App\Tests\Air\Silvester;

use App\Air\Silvester\SilvesterHour;
use App\Air\Silvester\SilvesterNight;
use App\Air\Silvester\SilvesterNightStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class SilvesterNightStorageTest extends TestCase
{
    private string $directory;
    private SilvesterNightStorage $storage;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/silvester-'.bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->directory.'/src');
        $this->storage = new SilvesterNightStorage($this->directory.'/src', $this->directory.'/var');
    }

    #[\Override]
    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testSavedNightCanBeReadAgain(): void
    {
        $night = SilvesterNightBuilder::build(2026, -3, medians: [-3 => 14.5]);

        $this->assertTrue($this->storage->save($night));
        $this->assertEquals($night, $this->storage->find(2026));
        $this->assertSame(['2026.json'], array_values(array_diff(scandir($this->directory.'/var'), ['.', '..'])));
    }

    public function testMoreHoursReplaceFewerHours(): void
    {
        $this->storage->save(SilvesterNightBuilder::build(2026, -3));

        $this->assertTrue($this->storage->save(SilvesterNightBuilder::build(2026, 2)));
        $this->assertCount(15, $this->storage->find(2026)->getUsableHours());
    }

    #[DataProvider('worseNightProvider')]
    public function testGoodFileIsNeverReplacedByWorseNight(SilvesterNight $worse): void
    {
        $good = SilvesterNightBuilder::build(2026);
        $this->storage->save($good);

        $this->assertFalse($this->storage->save($worse));
        $this->assertEquals($good, $this->storage->find(2026));
    }

    public static function worseNightProvider(): array
    {
        return [
            'leer' => [new SilvesterNight(2026, [])],
            'zu wenige Stationen' => [SilvesterNightBuilder::build(2026, stationCount: 199)],
            'deutlich weniger Stationen' => [SilvesterNightBuilder::build(2026, stationCount: 300)],
        ];
    }

    #[DataProvider('incompleteNightProvider')]
    public function testMissingHoursAreKeptFromEarlierImport(SilvesterNight $incomplete): void
    {
        $good = SilvesterNightBuilder::build(2026);
        $this->storage->save($good);
        $this->storage->save($incomplete);

        $this->assertEquals($good, $this->storage->find(2026));
    }

    public static function incompleteNightProvider(): array
    {
        return [
            'weniger Stunden' => [SilvesterNightBuilder::build(2026, 5)],
            'eine Stunde fehlt' => [SilvesterNightBuilder::build(2026, missing: [0])],
        ];
    }

    public function testHourBelowMinimumDoesNotBlockNewHours(): void
    {
        $this->storage->save($this->withStationCount(SilvesterNightBuilder::build(2026, -3), -3, 201));

        $this->assertTrue($this->storage->save($this->withStationCount(SilvesterNightBuilder::build(2026), -3, 199)));

        $night = $this->storage->find(2026);
        $this->assertTrue($night->isComplete());
        $this->assertSame(201, $night->getHour(-3)->stationCount);
    }

    public function testSmallLossesDoNotAddUp(): void
    {
        foreach ([350, 334, 318, 303, 288] as $stationCount) {
            $this->storage->save(SilvesterNightBuilder::build(2026, stationCount: $stationCount));
        }

        $this->assertSame(334, $this->storage->find(2026)->getHour(0)->stationCount);
        $this->assertSame(350, $this->storage->find(2026)->getHour(0)->peakStationCount);
    }

    public function testStationNameSurvivesOnlyForSameMaximum(): void
    {
        $this->storage->save(SilvesterNightBuilder::build(2026));
        $this->storage->save(new SilvesterNight(2026, [
            new SilvesterHour(0, 350, 71.0, 213.0, 710.0),
            new SilvesterHour(1, 350, 15.0, 45.0, 149.0),
        ]));

        $this->assertSame('Musterstadt', $this->storage->find(2026)->getHour(0)->maximumStation);
        $this->assertNull($this->storage->find(2026)->getHour(1)->maximumStation);
    }

    #[DataProvider('fetchTimeProvider')]
    public function testNewerImportWinsBetweenBundledAndRuntimeFile(string $bundledAt, string $runtimeAt, float $expected): void
    {
        $empty = $this->directory.'/leer';
        $bundled = SilvesterNightBuilder::build(2026, stationCount: 352, medians: [0 => 60.0]);
        $runtime = SilvesterNightBuilder::build(2026, stationCount: 340);

        (new SilvesterNightStorage($this->directory.'/src', $empty))->save(new SilvesterNight(2026, $bundled->getHours(), new \DateTimeImmutable($bundledAt)), true);
        (new SilvesterNightStorage($empty, $this->directory.'/var'))->save(new SilvesterNight(2026, $runtime->getHours(), new \DateTimeImmutable($runtimeAt)));

        $this->assertSame($expected, $this->storage->find(2026)->getHour(0)->median);
    }

    public static function fetchTimeProvider(): array
    {
        return [
            'eingecheckte Datei ist neuer' => ['2027-01-05 10:00', '2027-01-02 10:00', 60.0],
            'Laufzeitdatei ist neuer' => ['2027-01-05 10:00', '2027-01-06 10:00', 71.0],
        ];
    }

    private function withStationCount(SilvesterNight $night, int $hour, int $stationCount): SilvesterNight
    {
        return new SilvesterNight($night->year, array_map(
            static fn (SilvesterHour $entry): SilvesterHour => $entry->hour === $hour
                ? new SilvesterHour($hour, $stationCount, $entry->median, $entry->percentile90, $entry->maximum, $entry->maximumStation)
                : $entry,
            $night->getHours(),
        ));
    }

    public function testCorrectionWithSlightlyFewerStationsIsAccepted(): void
    {
        $this->storage->save(SilvesterNightBuilder::build(2026));

        $this->assertTrue($this->storage->save(SilvesterNightBuilder::build(2026, stationCount: 348)));
    }

    public function testEmptyNightIsNotWritten(): void
    {
        $this->assertFalse($this->storage->save(new SilvesterNight(2026, [])));
        $this->assertDirectoryDoesNotExist($this->directory.'/var');
    }

    #[DataProvider('brokenFileProvider')]
    public function testBrokenFileCountsAsMissing(string $content): void
    {
        $this->storage->save(SilvesterNightBuilder::build(2025), true);
        (new Filesystem())->dumpFile($this->directory.'/var/2026.json', $content);

        $this->assertNull($this->storage->find(2026));
        $this->assertCount(1, $this->storage->findAllUntil(2026));
        $this->assertTrue($this->storage->save(SilvesterNightBuilder::build(2026, -3)));
    }

    public static function brokenFileProvider(): array
    {
        return [
            'leer' => [''],
            'abgeschnitten' => ['{"year": 2026, "hours": ['],
            'falscher Zeitpunkt' => ['{"year": 2026, "fetchedAt": "kaputt", "hours": []}'],
            'falsches Jahr' => ['{"year": 2024, "hours": []}'],
            'falscher Typ' => ['{"year": 2026, "hours": [{"hour": "x", "stations": 1, "median": 1, "p90": 1, "max": 1, "maxStation": null}]}'],
            'Stunde außerhalb' => ['{"year": 2026, "hours": [{"hour": 40, "stations": 1, "median": 1, "p90": 1, "max": 1, "maxStation": null}]}'],
            'Zeile kein Objekt' => ['{"year": 2026, "hours": [1]}'],
        ];
    }

    public function testBundledNightWinsOverWorseRuntimeFile(): void
    {
        $this->storage->save(SilvesterNightBuilder::build(2026, 2));
        $this->storage->save(SilvesterNightBuilder::build(2026), true);

        $this->assertTrue($this->storage->find(2026)->isComplete());
    }

    public function testNightsAreSortedAndLimitedToLatestYear(): void
    {
        foreach ([2024, 2026, 2025] as $year) {
            $this->storage->save(SilvesterNightBuilder::build($year), 2024 === $year);
        }

        $years = array_map(static fn (SilvesterNight $night): int => $night->year, $this->storage->findAllUntil(2025));

        $this->assertSame([2025, 2024], $years);
    }

    public function testBundledNightsInRepositoryAreComplete(): void
    {
        $storage = new SilvesterNightStorage(dirname(__DIR__, 3).'/src/Air/Silvester/data', $this->directory.'/var');
        $nights = $storage->findAllUntil(2025);

        $this->assertCount(5, $nights);

        foreach ($nights as $night) {
            $this->assertTrue($night->isComplete());
        }

        $this->assertSame(71.0, $nights[0]->getHour(0)->median);
        $this->assertSame(23.0, $nights[4]->getHour(0)->median);
    }
}
