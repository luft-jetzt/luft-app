<?php declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class StructuredDataTest extends TestCase
{
    /** Ein Stationsname darf den Skriptblock weder beenden noch sein echtes Ende verschlucken lassen. */
    public function testNamesCannotBreakOutOfTheScriptBlock(): void
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2).'/templates'));
        // Die übrigen Bausteine brauchen Funktionen der App, dieser hier nicht.
        $twig->registerUndefinedFunctionCallback(static fn (string $name): TwigFunction => new TwigFunction($name, static fn (): string => ''));

        $data = ['name' => '"><script>alert(1)</script><!--<script> & Söhne'];
        $html = $twig->createTemplate("{% import 'Atmosphaere/_bausteine.html.twig' as b %}{{ b.json_ld(daten) }}")->render(['daten' => $data]);

        $this->assertSame(1, preg_match('#^<script type="application/ld\+json">([^<>&]+)</script>$#', $html, $match));
        $this->assertSame($data, json_decode($match[1], true));
    }
}
