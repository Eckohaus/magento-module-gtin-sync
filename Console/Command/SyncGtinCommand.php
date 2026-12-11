<?php
declare(strict_types=1);

namespace Eckohaus\GtinSync\Console\Command;

use Eckohaus\GtinSync\Model\CatalogImporter;
use Magento\Framework\App\Area;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Exception\LocalizedException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class SyncGtinCommand extends Command
{
public function __construct(
    private readonly CatalogImporter $catalogImporter,
    private readonly AppState $appState,
    ?string $name = null
) {
    parent::__construct($name);
}

protected function configure(): void
{
    $this->setName('eckohaus:gtin:sync')
        ->setDescription('Sync GS1 GTIN-13 .xlsx (Main sheet, Row 6+) into Magento catalog')
        ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Path to GS1 .xlsx file')
        ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview changes without saving')
        ->addOption('no-create', null, InputOption::VALUE_NONE, 'Do not create missing Virtual products')
        ->addOption('no-overwrite', null, InputOption::VALUE_NONE, 'Do not overwrite existing product attributes');
}

protected function execute(InputInterface $input, OutputInterface $output): int
{
    $file = (string) $input->getOption('file');
    if ($file === '') {
        $output->writeln('<error>[FILE ERROR] --file option is required.</error>');
        return Command::FAILURE;
    }

    $dryRun = (bool) $input->getOption('dry-run');
    $createMissing = !(bool) $input->getOption('no-create');
    $overwrite = !(bool) $input->getOption('no-overwrite');

    try {
        try {
            $this->appState->setAreaCode(Area::AREA_ADMINHTML);
        } catch (LocalizedException) {
            // Area code already set in current scope
        }

        $result = $this->catalogImporter->importFile($file, $dryRun, $createMissing, $overwrite);
    } catch (\Throwable $e) {
        $output->writeln('<error>[FILE ERROR] ' . $e->getMessage() . '</error>');
        return Command::FAILURE;
    }

    foreach ($result['logs'] as $line) {
        $output->writeln($line);
    }

    $output->writeln(sprintf(
        'Summary: Rows=%d, Created=%d, Updated=%d, Skipped(NoSKU)=%d, Skipped(Missing)=%d, Skipped(NoOverwrite)=%d, Errors=%d',
        $result['total_rows'],
        $result['created'],
        $result['updated'],
        $result['skipped_no_sku'],
        $result['skipped_missing'],
        $result['skipped_no_overwrite'],
        $result['errors']
    ));

    return $result['errors'] > 0 ? Command::FAILURE : Command::SUCCESS;
}
}