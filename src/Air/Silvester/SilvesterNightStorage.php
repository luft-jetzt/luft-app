<?php declare(strict_types=1);

namespace App\Air\Silvester;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Jahreswechsel als kleine JSON-Dateien: abgeschlossene Nächte liegen im Repo neben dieser
 * Klasse, frisch importierte unter var/silvester/.
 */
class SilvesterNightStorage
{
    private readonly Filesystem $filesystem;

    public function __construct(
        #[Autowire('%kernel.project_dir%/src/Air/Silvester/data')]
        private readonly string $bundledDirectory,
        #[Autowire('%kernel.project_dir%/var/silvester')]
        private readonly string $runtimeDirectory,
    ) {
        $this->filesystem = new Filesystem();
    }

    /** Liegt ein Jahr an beiden Orten, gilt der jüngere Abruf; bessere Stunden des älteren bleiben erhalten. */
    public function find(int $year): ?SilvesterNight
    {
        $bundled = $this->read($this->bundledDirectory, $year);
        $runtime = $this->read($this->runtimeDirectory, $year);

        if (null === $bundled || null === $runtime) {
            return $runtime ?? $bundled;
        }

        return $runtime->fetchedAt > $bundled->fetchedAt ? $bundled->updateWith($runtime) : $runtime->updateWith($bundled);
    }

    /** @return list<SilvesterNight> bis einschließlich $latestYear, neueste zuerst */
    public function findAllUntil(int $latestYear): array
    {
        $years = [];

        foreach ([$this->bundledDirectory, $this->runtimeDirectory] as $directory) {
            foreach (glob($directory.'/*.json') ?: [] as $filename) {
                $name = basename($filename, '.json');

                if (1 === preg_match('/^\d{4}$/', $name) && (int) $name <= $latestYear) {
                    $years[(int) $name] = true;
                }
            }
        }

        krsort($years);

        return array_values(array_filter(array_map($this->find(...), array_keys($years))));
    }

    /** Der Stand, der nach dem Speichern dieses Abrufs gilt. */
    public function mergeWithExisting(SilvesterNight $night): SilvesterNight
    {
        return $this->find($night->year)?->updateWith($night) ?? $night;
    }

    /**
     * Schreibt atomar (temporäre Datei, dann umbenennen) und ersetzt nie bessere Stunden.
     *
     * @return bool false, wenn der Abruf keine einzige brauchbare Neuerung enthält; dann bleibt alles, wie es ist
     */
    public function save(SilvesterNight $night, bool $bundled = false): bool
    {
        $existing = $this->find($night->year) ?? new SilvesterNight($night->year, []);

        if (!$existing->accepts($night)) {
            return false;
        }

        $this->filesystem->dumpFile(
            $this->filename($bundled ? $this->bundledDirectory : $this->runtimeDirectory, $night->year),
            $this->encode($existing->updateWith($night)),
        );

        return true;
    }

    private function filename(string $directory, int $year): string
    {
        return sprintf('%s/%d.json', $directory, $year);
    }

    private function encode(SilvesterNight $night): string
    {
        $rows = [];

        foreach ($night->getHours() as $hour) {
            // Der Höchststand steht nur dabei, wenn er von der aktuellen Zahl abweicht.
            $peak = $hour->peakStationCount > $hour->stationCount ? ['peakStations' => $hour->peakStationCount] : [];

            $rows[] = '        '.json_encode([
                'hour' => $hour->hour,
                'stations' => $hour->stationCount,
                'median' => $hour->median,
                'p90' => $hour->percentile90,
                'max' => $hour->maximum,
                'maxStation' => $hour->maximumStation,
            ] + $peak, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $fetchedAt = null === $night->fetchedAt ? '' : sprintf("    \"fetchedAt\": \"%s\",\n", $night->fetchedAt->format(\DATE_ATOM));

        // Eine Zeile je Stunde: im Diff lesbar.
        return sprintf("{\n    \"year\": %d,\n%s    \"hours\": [\n%s\n    ]\n}\n", $night->year, $fetchedAt, implode(",\n", $rows));
    }

    /** Eine unlesbare Datei gilt als nicht vorhanden, damit die Seite trotzdem funktioniert. */
    private function read(string $directory, int $year): ?SilvesterNight
    {
        $filename = $this->filename($directory, $year);
        $content = is_file($filename) ? @file_get_contents($filename) : false;
        $data = false === $content ? null : json_decode($content, true);

        if (!is_array($data) || ($data['year'] ?? null) !== $year || !is_array($data['hours'] ?? null)) {
            return null;
        }

        try {
            return new SilvesterNight($year, array_map(static fn (array $row): SilvesterHour => new SilvesterHour(
                $row['hour'],
                $row['stations'],
                $row['median'],
                $row['p90'],
                $row['max'],
                $row['maxStation'],
                $row['peakStations'] ?? null,
            ), array_values($data['hours'])), isset($data['fetchedAt']) ? new \DateTimeImmutable($data['fetchedAt']) : null);
        } catch (\TypeError|\ErrorException|\InvalidArgumentException|\DateMalformedStringException) {
            return null;
        }
    }
}
