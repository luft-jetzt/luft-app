<?php declare(strict_types=1);

namespace App\Twig\Extension;

use App\Air\Pollutant\PollutantInterface;
use App\Air\Verdict\AirVerdict;
use App\Air\Verdict\Measurement;
use App\Air\Verdict\StationLabel;
use Psr\Clock\ClockInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Helfer für das Seitengerüst: bildet die interne Belastungsstufe (0–6) auf die fünf Anzeigestufen
 * ab und liefert Urteil, Empfehlung, Farben und Beschriftungen dazu.
 *
 * Interne App-Skala: 0 = keine Daten, 1–2 grün, 3–4 gelb, 5–6 rot.
 * Anzeige: 1 sehr gut · 2 gut · 3 mäßig · 4 schlecht · 5 sehr schlecht · 0 ohne Urteil.
 */
class AtmosphaereTwigExtension extends AbstractExtension
{
    private const array SKY_LEVEL = [0 => 0, 1 => 1, 2 => 2, 3 => 3, 4 => 3, 5 => 4, 6 => 5];

    private const array VERDICT = [
        0 => 'Keine Daten',
        1 => 'Sehr gut',
        2 => 'Gut',
        3 => 'Mäßig',
        4 => 'Schlecht',
        5 => 'Sehr schlecht',
    ];

    private const array SUBTITLE = [
        0 => 'Hier liegen gerade keine aktuellen Messwerte vor.',
        1 => 'Beste Luft, du kannst unbeschwert raus.',
        2 => 'Unbedenklich. Genieß die frische Luft.',
        3 => 'Wenn du empfindlich bist, streng dich draußen etwas weniger an.',
        4 => 'Anstrengenden Sport im Freien lässt du heute besser.',
        5 => 'Bleib möglichst drinnen und halte die Fenster geschlossen.',
    ];

    /** Farbe des Himmels für die Browserleiste, [hell, dunkel]. Muss zu den .himmel-Regeln in atmosphaere.scss passen. */
    private const array SKY_COLOR = [
        'ruhe' => ['#a9d3f2', '#12314a'],
        'karte' => ['#d5e4ec', '#0c2636'],
        '1' => ['#45cbbb', '#064a45'],
        '2' => ['#8ed163', '#234a12'],
        '3' => ['#f8cd45', '#574200'],
        '4' => ['#f78c50', '#64260a'],
        '5' => ['#a52f64', '#591236'],
    ];

    /** Kürzere Namen, als die Schadstoffklassen (und damit die API) sie führen. */
    private const array POLLUTANT_NAME = [
        'pm25' => 'Feinstaub PM2,5',
        'uvindex' => 'UV-Index',
        'uvindex_max' => 'UV-Index, Tageshöchstwert',
    ];

    /** Namen für schmale Tabellenspalten, sofern die Kurzform des Schadstoffs nicht passt. */
    private const array POLLUTANT_COLUMN = [
        'pm25' => 'PM<sub>2,5</sub>',
        'uvindex' => 'UV',
        'uvindex_max' => 'UV max.',
        'temperature' => 'Temp.',
    ];

    private const array WEEKDAY = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];

    private const array MONTH = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public function __construct(private readonly ?ClockInterface $clock = null)
    {
    }

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('at_sky_level', $this->skyLevel(...)),
            new TwigFunction('at_sky_color', $this->skyColor(...)),
            new TwigFunction('at_verdict', $this->verdict(...)),
            new TwigFunction('at_subtitle', $this->subtitle(...)),
            new TwigFunction('at_reason', $this->reason(...)),
            new TwigFunction('at_pollutant_name', $this->pollutantName(...)),
            new TwigFunction('at_pollutant_column', $this->pollutantColumn(...), ['is_safe' => ['html']]),
            new TwigFunction('at_weekday', $this->weekday(...)),
            new TwigFunction('at_date', $this->date(...)),
            new TwigFunction('at_date_range', $this->dateRange(...)),
            new TwigFunction('at_time_ago', $this->timeAgo(...)),
            new TwigFunction('at_station_name', StationLabel::name(...)),
            new TwigFunction('at_station_kind', StationLabel::kind(...)),
        ];
    }

    /** Interne Stufe 0–6 → Anzeigestufe 0–5. */
    public function skyLevel(int $pollutionLevel): int
    {
        return self::SKY_LEVEL[max(0, min(6, $pollutionLevel))];
    }

    /** @param string $sky Anzeigestufe 1–5, „karte" oder „ruhe" */
    public function skyColor(string $sky, bool $dark = false): string
    {
        return (self::SKY_COLOR[$sky] ?? self::SKY_COLOR['ruhe'])[$dark ? 1 : 0];
    }

    /** Urteil aus der Anzeigestufe (0–5). */
    public function verdict(int $skyLevel): string
    {
        return self::VERDICT[$skyLevel] ?? self::VERDICT[0];
    }

    public function subtitle(int $skyLevel): string
    {
        return self::SUBTITLE[$skyLevel] ?? self::SUBTITLE[0];
    }

    /** Welcher Schadstoff das Urteil bestimmt, z. B. „Ozon gibt den Ausschlag". */
    public function reason(AirVerdict $verdict): string
    {
        $decisive = array_map(fn (Measurement $measurement): string => $this->pollutantName($measurement->pollutant), $verdict->getDecisive());

        return match (true) {
            [] === $decisive => 'ohne Bewertung',
            1 === $verdict->level => count($decisive) > 1 ? 'alle Werte sind niedrig' : 'der Wert ist niedrig',
            1 === count($decisive) => sprintf('%s gibt den Ausschlag', $decisive[0]),
            2 === count($decisive) => sprintf('%s und %s geben den Ausschlag', ...$decisive),
            default => sprintf('%d Werte geben den Ausschlag', count($decisive)),
        };
    }

    public function pollutantName(PollutantInterface $pollutant): string
    {
        return self::POLLUTANT_NAME[$pollutant->getIdentifier()] ?? $pollutant->getName();
    }

    /** Spaltentitel als HTML, z. B. „PM<sub>10</sub>". Kommt fest aus dem Code, nie aus Messdaten. */
    public function pollutantColumn(PollutantInterface $pollutant): string
    {
        return self::POLLUTANT_COLUMN[$pollutant->getIdentifier()] ?? $pollutant->getShortNameHtml();
    }

    // Datumsangaben in der Zeitzone des übergebenen Zeitpunkts

    public function weekday(\DateTimeInterface $date): string
    {
        return self::WEEKDAY[(int) $date->format('w')];
    }

    /** „3. Januar 2027", ohne Jahr „3. Januar". */
    public function date(\DateTimeInterface $date, bool $withYear = true): string
    {
        return sprintf('%d. %s%s', $date->format('j'), self::MONTH[(int) $date->format('n')], $withYear ? $date->format(' Y') : '');
    }

    /** „31. Dezember 2026", „29. bis 31. Dezember 2026", „30. Dezember 2026 bis 2. Januar 2027". */
    public function dateRange(\DateTimeInterface $first, \DateTimeInterface $last): string
    {
        return match (true) {
            $first->format('Y-m-d') === $last->format('Y-m-d') => $this->date($last),
            $first->format('Y-m') === $last->format('Y-m') => sprintf('%d. bis %s', $first->format('j'), $this->date($last)),
            default => sprintf('%s bis %s', $this->date($first, $first->format('Y') !== $last->format('Y')), $this->date($last)),
        };
    }

    /** Relative Zeitangabe wie timeAgo() in assets/js/modules/TimeAgo.js. */
    public function timeAgo(\DateTimeInterface $dateTime): string
    {
        $seconds = ($this->clock?->now()->getTimestamp() ?? time()) - $dateTime->getTimestamp();
        $days = (int) round($seconds / 86400);

        return match (true) {
            $seconds < 90 => 'gerade eben',
            $seconds < 3600 => sprintf('vor %d Min', intdiv($seconds, 60)),
            $seconds < 86400 => sprintf('vor %d Std', round($seconds / 3600)),
            1 === $days => 'vor 1 Tag',
            default => sprintf('vor %d Tagen', $days),
        };
    }
}
