<?php declare(strict_types=1);

namespace App\Air\Silvester;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Holt PM10-Stundenmittel (component 1, scope 2) und Stationsnamen vom Umweltbundesamt. */
class UbaSilvesterClient
{
    private const string BASE_URL = 'https://luftdaten.umweltbundesamt.de/api/air-data/v4/';
    private const int STATION_NAME_INDEX = 2;

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /** @return array<array-key, mixed> Stations-ID => [Beginn => [component, scope, Wert, Ende, Index]] */
    public function fetchMeasures(int $year): array
    {
        return $this->fetch('measures/json', 'data', $year, ['component' => 1, 'scope' => 2]);
    }

    /** @return array<array-key, string> Stations-ID => Name */
    public function fetchStationNames(int $year): array
    {
        $names = [];

        foreach ($this->fetch('meta/json', 'stations', $year, ['use' => 'measure']) as $stationId => $station) {
            $name = is_array($station) ? ($station[self::STATION_NAME_INDEX] ?? null) : null;

            if (is_string($name) && '' !== trim($name)) {
                $names[$stationId] = trim($name);
            }
        }

        if ([] === $names) {
            throw new SilvesterImportException('Die Stationsliste des Umweltbundesamts ist leer.');
        }

        return $names;
    }

    /**
     * @param array<string, int|string> $query
     *
     * @return array<array-key, mixed>
     */
    private function fetch(string $path, string $key, int $year, array $query): array
    {
        try {
            $response = $this->httpClient->request('GET', self::BASE_URL.$path, [
                'query' => $query + [
                    'date_from' => sprintf('%d-12-31', $year),
                    'time_from' => 1,
                    'date_to' => sprintf('%d-01-01', $year + 1),
                    'time_to' => 24,
                    'lang' => 'de',
                ],
                'timeout' => 20,
                'max_duration' => 60,
            ]);

            $statusCode = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $exception) {
            throw new SilvesterImportException(sprintf('Das Umweltbundesamt ist nicht erreichbar: %s', $exception->getMessage()), 0, $exception);
        }

        if (200 !== $statusCode) {
            throw new SilvesterImportException(sprintf('Das Umweltbundesamt antwortet mit HTTP-Status %d (%s).', $statusCode, $path));
        }

        $payload = json_decode($content, true);

        if (!is_array($payload)) {
            throw new SilvesterImportException(sprintf('Die Antwort des Umweltbundesamts ist kein gültiges JSON (%s).', $path));
        }

        if (!is_array($payload[$key] ?? null)) {
            throw new SilvesterImportException(sprintf('In der Antwort des Umweltbundesamts fehlt das Feld „%s" (%s).', $key, $path));
        }

        return $payload[$key];
    }
}
