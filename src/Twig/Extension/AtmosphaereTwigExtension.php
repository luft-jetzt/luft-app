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
            new TwigFunction('at_scale_position', $this->scalePosition(...)),
            new TwigFunction('at_reason', $this->reason(...)),
            new TwigFunction('at_pollutant_name', $this->pollutantName(...)),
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

    /** Position des Skalenmarkers in Prozent (Himmel-Zustand 1–5 → 10 %…90 %). */
    public function scalePosition(int $skyLevel): int
    {
        return match ($skyLevel) {
            1 => 10, 2 => 32, 3 => 52, 4 => 72, 5 => 92,
            default => 50,
        };
    }
}
