<?php declare(strict_types=1);

namespace App\Command;

use App\Air\Silvester\SilvesterCalendar;
use App\Air\Silvester\SilvesterImportException;
use App\Air\Silvester\SilvesterNight;
use App\Air\Silvester\SilvesterNightFactory;
use App\Air\Silvester\SilvesterNightStorage;
use App\Air\Silvester\UbaSilvesterClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Exception\IOException;

#[AsCommand(
    name: 'luft:silvester:import',
    description: 'Feinstaub (PM10) rund um den Jahreswechsel vom Umweltbundesamt holen und je Stunde verdichten',
)]
class SilvesterImportCommand extends Command
{
    public function __construct(
        private readonly UbaSilvesterClient $client,
        private readonly SilvesterNightFactory $nightFactory,
        private readonly SilvesterNightStorage $storage,
        private readonly SilvesterCalendar $calendar,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('year', null, InputOption::VALUE_REQUIRED, 'Jahr des 31. Dezember, ohne Angabe der jüngste Jahreswechsel')
            ->addOption('bundle', null, InputOption::VALUE_NONE, 'Vollständige Nacht zum Einchecken nach src/Air/Silvester/data/ schreiben');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $latestYear = $this->calendar->getLatestYear();
        $year = $input->getOption('year') ?? (string) $latestYear;

        if (1 !== preg_match('/^\d{4}$/', $year) || (int) $year > $latestYear) {
            $io->error(sprintf('Ungültiges Jahr „%s": Erwartet wird das Jahr eines 31. Dezember bis höchstens %d.', $year, $latestYear));

            return Command::INVALID;
        }

        $year = (int) $year;
        $label = SilvesterNight::labelForYear($year);
        $bundle = (bool) $input->getOption('bundle');

        try {
            $measures = $this->client->fetchMeasures($year);
            $night = $this->nightFactory->create($year, $measures, []);

            if (0 === $night->getValueCount()) {
                return $this->reportEmpty($io, $year, $label);
            }

            $night = $this->nightFactory->create($year, $measures, $this->client->fetchStationNames($year), $this->calendar->now());
            $merged = $this->storage->mergeWithExisting($night);

            if ($bundle && !$merged->isComplete()) {
                $io->error(sprintf('Der Jahreswechsel %s ist noch nicht vollständig und wurde nicht nach src/ geschrieben.', $label));

                return Command::FAILURE;
            }

            $saved = $this->storage->save($night, $bundle);
        } catch (SilvesterImportException|IOException $exception) {
            $io->error([$exception->getMessage(), 'Vorhandene Daten bleiben unverändert.']);

            return Command::FAILURE;
        }

        if (!$saved) {
            $io->error(sprintf('Der neue Abruf für %s enthält in jeder Stunde weniger Werte als die vorhandenen Daten. Die vorhandenen Daten bleiben.', $label));

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Jahreswechsel %s gespeichert: %d von %d Stunden mit genug Stationen.',
            $label,
            count($merged->getUsableHours()),
            count($merged->getHours()),
        ));

        $keptHours = count(array_diff_key($merged->getUsableHours(), $night->getUsableHours()));

        if ($keptHours > 0) {
            $io->note(sprintf('%d Stunden fehlen im neuen Abruf oder haben zu wenige Stationen. Dafür bleiben die früheren Werte.', $keptHours));
        }

        return Command::SUCCESS;
    }

    private function reportEmpty(SymfonyStyle $io, int $year, string $label): int
    {
        if ($this->calendar->isRunning($year)) {
            $io->note(sprintf('Das Umweltbundesamt hat für %s noch keine Werte veröffentlicht. Vorhandene Daten bleiben unverändert.', $label));

            return Command::SUCCESS;
        }

        $io->error(sprintf('Das Umweltbundesamt liefert für %s keine Werte. Vorhandene Daten bleiben unverändert.', $label));

        return Command::FAILURE;
    }
}
