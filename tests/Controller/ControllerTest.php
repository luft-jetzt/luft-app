<?php declare(strict_types=1);

namespace App\Tests\Controller\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

class ControllerTest extends WebTestCase
{
    public function testFrontpage(): void
    {
        $client = $client = static::createClient();

        $client->request('GET', '/');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
    }

    public function testImpressPage(): void
    {
        $client = $client = static::createClient();

        $client->request('GET', '/impress');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h2', 'Impressum');
    }

    public function testPrivacyPage(): void
    {
        $client = $client = static::createClient();

        $client->request('GET', '/privacy');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h2', 'Datenschutzerklärung');
    }

    public function testLimitsPage(): void
    {
        $client = static::createClient();

        $client->request('GET', '/grenzwerte');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('.tabelle tbody tr:last-child', 'über 100 µg/m³');
        $this->assertStringNotContainsString('air_quality.', (string) $client->getResponse()->getContent());
    }

    public function testSilvesterPage(): void
    {
        $client = static::createClient();

        $client->request('GET', '/silvester');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('h1', 'Feinstaub an Silvester');
        $this->assertSelectorCount(24, '.sv-table tbody tr');
    }

    #[DataProvider('silvesterLinkProvider')]
    public function testFrontpageLinksToSilvesterOnlyAroundNewYear(string $now, int $expectedLinks): void
    {
        $client = static::createClient();
        static::getContainer()->set('clock', new MockClock($now, 'Europe/Berlin'));

        $client->request('GET', '/');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorCount($expectedLinks, 'a[href="/silvester"]');
    }

    public static function silvesterLinkProvider(): array
    {
        return [
            'Silvester' => ['2026-12-31 12:00:00', 1],
            'Ende Januar' => ['2027-01-31 12:00:00', 1],
            'Februar' => ['2027-02-01 12:00:00', 0],
        ];
    }
}
