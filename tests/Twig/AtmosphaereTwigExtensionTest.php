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
