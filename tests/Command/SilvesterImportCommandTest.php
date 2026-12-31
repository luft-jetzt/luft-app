<?php declare(strict_types=1);

namespace App\Tests\Command;

use App\Air\Silvester\SilvesterCalendar;
use App\Air\Silvester\SilvesterNightFactory;
use App\Air\Silvester\SilvesterNightStorage;
use App\Air\Silvester\UbaSilvesterClient;
use App\Command\SilvesterImportCommand;
use App\Tests\Air\Silvester\SilvesterNightBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class SilvesterImportCommandTest extends TestCase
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

    public function testRunningNightIsImported(): void
    {
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->assertStringContainsString('date_from=2026-12-31', $url);
            $this->assertStringContainsString('date_to=2027-01-01', $url);

            if (str_contains($url, '/meta/json')) {
                return $this->json(['stations' => ['0' => ['0', 'DEXX001', 'Musterstadt']]]);
            }

            $this->assertStringContainsString('component=1&scope=2', $url);

            return $this->json(['data' => array_fill(0, 250, ['2027-01-01 00:00:00' => [1, 2, 70, '2027-01-01 01:00:00', '1']])]);
        });

        $tester = $this->createTester($client);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('1 von 24 Stunden', $tester->getDisplay());

        $hour = $this->storage->find(2026)?->getHour(0);
        $this->assertSame(250, $hour?->stationCount);
        $this->assertSame(70.0, $hour->median);
        $this->assertSame('Musterstadt', $hour->maximumStation);
        $this->assertSame('2027-01-01T03:00:00+01:00', $this->storage->find(2026)->fetchedAt?->format(\DATE_ATOM));
    }

    public function testEmptyAnswerForRunningNightIsNoFailure(): void
    {
        $tester = $this->createTester(new MockHttpClient($this->json(['data' => []])));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('noch keine Werte', $tester->getDisplay());
        $this->assertNull($this->storage->find(2026));
    }

    public function testEmptyAnswerForPastNightFails(): void
    {
        $tester = $this->createTester(new MockHttpClient($this->json(['data' => []])));

        $this->assertSame(Command::FAILURE, $tester->execute(['--year' => '2024']));
    }

    #[DataProvider('brokenResponseProvider')]
    public function testBrokenAnswerFailsAndKeepsExistingData(MockResponse $response, string $message): void
    {
        $existing = SilvesterNightBuilder::build(2026, 2);
        $this->storage->save($existing);

        $tester = $this->createTester(new MockHttpClient($response));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString($message, preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertEquals($existing, $this->storage->find(2026));
    }

    public static function brokenResponseProvider(): array
    {
        return [
            'HTTP-Fehler' => [new MockResponse('{"data":{}}', ['http_code' => 503]), 'HTTP-Status 503'],
            'kein JSON' => [new MockResponse('<html>Wartung</html>'), 'kein gültiges JSON'],
            'Feld fehlt' => [new MockResponse('{"error":"x"}'), 'fehlt das Feld „data"'],
            'nicht erreichbar' => [new MockResponse('', ['error' => 'Timeout']), 'nicht erreichbar'],
        ];
    }

    public function testWorseAnswerKeepsExistingData(): void
    {
        $existing = SilvesterNightBuilder::build(2026, 2);
        $this->storage->save($existing);

        $tester = $this->createTester(new MockHttpClient([
            $this->json(['data' => ['1' => ['2027-01-01 00:00:00' => [1, 2, 70, '2027-01-01 01:00:00', '1']]]]),
            $this->json(['stations' => ['1' => ['1', 'DEXX001', 'Musterstadt']]]),
        ]));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertEquals($existing, $this->storage->find(2026));
    }

    public function testEmptyStationListFailsAndKeepsExistingData(): void
    {
        $existing = SilvesterNightBuilder::build(2026, 2);
        $this->storage->save($existing);

        $tester = $this->createTester(new MockHttpClient([
            $this->json(['data' => array_fill(0, 350, ['2027-01-01 00:00:00' => [1, 2, 70, '2027-01-01 01:00:00', '1']])]),
            $this->json(['stations' => new \stdClass()]),
        ]));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Stationsliste', $tester->getDisplay());
        $this->assertEquals($existing, $this->storage->find(2026));
    }

    #[DataProvider('invalidYearProvider')]
    public function testInvalidYearIsRejectedWithoutRequest(string $year): void
    {
        $client = new MockHttpClient([]);

        $this->assertSame(Command::INVALID, $this->createTester($client)->execute(['--year' => $year]));
        $this->assertSame(0, $client->getRequestsCount());
    }

    public static function invalidYearProvider(): array
    {
        return [['abc'], ['2027'], ['26'], ['']];
    }

    private function createTester(MockHttpClient $client): CommandTester
    {
        return new CommandTester(new SilvesterImportCommand(
            new UbaSilvesterClient($client),
            new SilvesterNightFactory(),
            $this->storage,
            new SilvesterCalendar(new MockClock('2027-01-01 03:00', 'Europe/Berlin')),
        ));
    }

    private function json(array $payload): MockResponse
    {
        return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
