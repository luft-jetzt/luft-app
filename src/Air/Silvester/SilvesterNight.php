<?php declare(strict_types=1);

namespace App\Air\Silvester;

/**
 * Ein Jahreswechsel von 12 Uhr am 31. Dezember bis 12 Uhr am 1. Januar.
 * $year ist das Jahr des 31. Dezember.
 */
final readonly class SilvesterNight
{
    public const int FIRST_HOUR = -12;
    public const int LAST_HOUR = 11;

    /** @var array<int, SilvesterHour> lückenlos von FIRST_HOUR bis LAST_HOUR */
    private array $hours;

    /** @param iterable<SilvesterHour> $hours */
    public function __construct(public int $year, iterable $hours, public ?\DateTimeImmutable $fetchedAt = null)
    {
        $complete = [];

        foreach (range(self::FIRST_HOUR, self::LAST_HOUR) as $hour) {
            $complete[$hour] = new SilvesterHour($hour);
        }

        foreach ($hours as $hour) {
            if (!isset($complete[$hour->hour])) {
                throw new \InvalidArgumentException(sprintf('Stunde %d liegt außerhalb des Zeitraums.', $hour->hour));
            }

            $complete[$hour->hour] = $hour;
        }

        $this->hours = $complete;
    }

    /** @return array<int, SilvesterHour> */
    public function getHours(): array
    {
        return $this->hours;
    }

    public function getHour(int $hour): SilvesterHour
    {
        return $this->hours[$hour];
    }

    /** @return array<int, SilvesterHour> */
    public function getUsableHours(): array
    {
        return array_filter($this->hours, static fn (SilvesterHour $hour): bool => $hour->isUsable());
    }

    public function isComplete(): bool
    {
        return count($this->getUsableHours()) === count($this->hours);
    }

    /** z. B. „2025/26" */
    public function getLabel(): string
    {
        return self::labelForYear($this->year);
    }

    public static function labelForYear(int $year): string
    {
        return sprintf('%d/%02d', $year, ($year + 1) % 100);
    }

    public function getValueCount(): int
    {
        return array_sum(array_map(static fn (SilvesterHour $hour): int => $hour->stationCount, $this->hours));
    }

    /** Stundenweise zusammengeführt: Neue Stunden kommen hinzu, eine gute wird nie durch eine schlechtere ersetzt. */
    public function updateWith(self $newer): self
    {
        return new self(
            $this->year,
            array_map(static fn (SilvesterHour $hour): SilvesterHour => $hour->updateWith($newer->getHour($hour->hour)), $this->hours),
            $newer->fetchedAt ?? $this->fetchedAt,
        );
    }

    /** Enthält der neuere Abruf wenigstens eine Stunde, die übernommen wird? */
    public function accepts(self $newer): bool
    {
        return array_any($this->hours, static fn (SilvesterHour $hour): bool => $hour->accepts($newer->getHour($hour->hour)));
    }
}
