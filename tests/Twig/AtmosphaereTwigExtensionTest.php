<?php declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\Extension\AtmosphaereTwigExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

class AtmosphaereTwigExtensionTest extends TestCase
{
    #[DataProvider('ages')]
    public function testTimeAgo(string $expected, int $seconds): void
    {
        $clock = new MockClock('2026-12-31 12:00:00', 'UTC');

        $this->assertSame($expected, (new AtmosphaereTwigExtension($clock))->timeAgo($clock->now()->modify(sprintf('-%d seconds', $seconds))));
    }

    /** @return iterable<string, array{string, int}> */
    public static function ages(): iterable
    {
        yield 'eben' => ['gerade eben', 30];
        yield 'Minuten' => ['vor 44 Min', 44 * 60];
        yield 'Stunden' => ['vor 20 Std', 20 * 3600];
        yield 'ein Tag' => ['vor 1 Tag', 86400];
        yield 'Tage' => ['vor 30 Tagen', 30 * 86400];
    }

    #[DataProvider('dateRanges')]
    public function testDateRange(string $expected, string $first, string $last): void
    {
        $this->assertSame($expected, (new AtmosphaereTwigExtension())->dateRange(new \DateTimeImmutable($first), new \DateTimeImmutable($last)));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function dateRanges(): iterable
    {
        yield 'ein Tag' => ['1. März 2026', '2026-03-01 00:00', '2026-03-01 23:00'];
        yield 'ein Monat' => ['1. bis 31. März 2026', '2026-03-01', '2026-03-31'];
        yield 'zwei Monate' => ['30. April bis 2. Mai 2026', '2026-04-30', '2026-05-02'];
        yield 'zwei Jahre' => ['30. Dezember 2026 bis 2. Januar 2027', '2026-12-30', '2027-01-02'];
        yield 'gleicher Monat, anderes Jahr' => ['1. Mai 2025 bis 1. Mai 2026', '2025-05-01', '2026-05-01'];
    }

    public function testWeekday(): void
    {
        $this->assertSame(['Donnerstag', 'Sonntag'], array_map((new AtmosphaereTwigExtension())->weekday(...), [new \DateTimeImmutable('2026-12-31'), new \DateTimeImmutable('2027-01-03')]));
    }

    /** Die Farben der Browserleiste stehen in PHP, die des Himmels in SCSS: Beide müssen gleich sein. */
    public function testSkyColorsMatchStylesheet(): void
    {
        $scss = (string) file_get_contents(dirname(__DIR__, 2).'/assets/scss/atmosphaere.scss');
        [$light, $dark] = explode('@media (prefers-color-scheme: dark)', $scss, 3);
        $extension = new AtmosphaereTwigExtension();

        foreach (range(1, 5) as $level) {
            $this->assertStringContainsString(sprintf('--stufe-%d: %s;', $level, $extension->skyColor((string) $level)), $light);
            $this->assertMatchesRegularExpression(sprintf('/\.himmel--%d\s+\{ --himmel: %s;/', $level, $extension->skyColor((string) $level, true)), $dark);
        }

        foreach ([[$light, false], [$dark, true]] as [$styles, $isDark]) {
            $this->assertMatchesRegularExpression(sprintf('/\.himmel\s+\{ --himmel: %s;/', $extension->skyColor('ruhe', $isDark)), $styles);
            $this->assertStringContainsString(sprintf('--wasser: %s;', $extension->skyColor('karte', $isDark)), $styles);
        }
    }
}
