<?php
declare(strict_types=1);

namespace Eckohaus\GtinSync\Console\Command;

use Eckohaus\GtinSync\Model\GtinValidator;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use RuntimeException;
use SimpleXMLElement;
use SplFileObject;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use ZipArchive;

class SyncGtinCommand extends Command
{
    private const OPTION_FILE = 'file';
    private const OPTION_DRY_RUN = 'dry-run';

    public function __construct(
        private readonly GtinValidator $gtinValidator,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly State $appState,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('eckohaus:gtin:sync')
            ->setDescription('Validate and sync product GTINs from GS1 XLSX exports (compatible with CSV and Google Sheets exports)')
            ->addOption(
                self::OPTION_FILE,
                null,
                InputOption::VALUE_REQUIRED,
                'Path to .xlsx (primary GS1 export) or .csv file with sku and gtin columns'
            )
            ->addOption(
                self::OPTION_DRY_RUN,
                null,
                InputOption::VALUE_NONE,
                'Validate rows and preview changes without saving products'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $filePath = (string) $input->getOption(self::OPTION_FILE);
        $dryRun = (bool) $input->getOption(self::OPTION_DRY_RUN);

        if ($filePath === '' || !is_readable($filePath)) {
            $output->writeln('<error>Readable --file path is required.</error>');
            return Command::FAILURE;
        }

        if (!$dryRun) {
            try {
                $this->appState->setAreaCode(Area::AREA_ADMINHTML);
            } catch (LocalizedException) {
                // Area code already set
            }
        }

        try {
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            $rows = ($ext === 'xlsx') ? $this->readXlsxRows($filePath) : $this->readCsvRows($filePath);
        } catch (Throwable $e) {
            $output->writeln(sprintf('<error>[FILE ERROR]</error> %s', $e->getMessage()));
            return Command::FAILURE;
        }

        $lineNum = 0;
        $updated = 0;
        $errors = 0;

        foreach ($rows as $row) {
            $lineNum++;
            if (!is_array($row) || count($row) < 2) {
                continue;
            }

            $col0 = trim((string) ($row[0] ?? ''));
            $col1 = trim((string) ($row[1] ?? ''));

            if ($lineNum === 1 && strtolower($col0) === 'sku' && strtolower($col1) === 'gtin') {
                continue;
            }

            if ($col0 === '' && $col1 === '') {
                continue;
            }

            try {
                $gtin = $this->gtinValidator->normalizeAndValidate($col1);
                $product = $this->productRepository->get($col0);
                $currentGtin = (string) ($product->getCustomAttribute('gtin')?->getValue() ?? '');

                if ($currentGtin === $gtin) {
                    $output->writeln(sprintf('<info>[SKIP]</info> SKU %s already has GTIN %s', $col0, $gtin));
                    continue;
                }

                if ($dryRun) {
                    $output->writeln(sprintf('<comment>[DRY-RUN]</comment> SKU %s -> GTIN %s', $col0, $gtin));
                } else {
                    $product->setCustomAttribute('gtin', $gtin);
                    $this->productRepository->save($product);
                    $output->writeln(sprintf('<info>[UPDATED]</info> SKU %s -> GTIN %s', $col0, $gtin));
                }

                $updated++;
            } catch (NoSuchEntityException) {
                $output->writeln(sprintf('<error>[MISSING SKU]</error> Row %d: SKU "%s" not found', $lineNum, $col0));
                $errors++;
            } catch (Throwable $e) {
                $output->writeln(sprintf('<error>[ERROR]</error> Row %d (SKU "%s"): %s', $lineNum, $col0, $e->getMessage()));
                $errors++;
            }
        }

        $output->writeln(sprintf('Done. Processed/Updated: %d | Errors: %d | Dry-Run: %s', $updated, $errors, $dryRun ? 'yes' : 'no'));
        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readCsvRows(string $filePath): array
    {
        $file = new SplFileObject($filePath, 'r');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);

        $rows = [];
        foreach ($file as $row) {
            if (is_array($row)) {
                $rows[] = array_map(static fn($val): string => (string) ($val ?? ''), $row);
            }
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readXlsxRows(string $filePath): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to read .xlsx files.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException(sprintf('Unable to open XLSX archive: %s', $filePath));
        }

        $sharedStrings = [];
        $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedStringsXml !== false) {
            $ss = new SimpleXMLElement($sharedStringsXml);
            foreach ($ss->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string) $si->t;
                } elseif (isset($si->r)) {
                    $text = '';
                    foreach ($si->r as $run) {
                        $text .= (string) $run->t;
                    }
                    $sharedStrings[] = $text;
                } else {
                    $sharedStrings[] = '';
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('Worksheet xl/worksheets/sheet1.xml not found inside XLSX file.');
        }

        $sheet = new SimpleXMLElement($sheetXml);
        $rows = [];

        if (!isset($sheet->sheetData->row)) {
            return $rows;
        }

        foreach ($sheet->sheetData->row as $rowNode) {
            $rowValues = [];
            foreach ($rowNode->c as $cell) {
                $ref = (string) $cell['r'];
                $colLetters = preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?? '';
                $colIndex = $this->columnLettersToIndex($colLetters);
                $type = (string) $cell['t'];

                if ($type === 's') {
                    $idx = (int) $cell->v;
                    $value = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string) ($cell->is->t ?? '');
                } else {
                    $value = (string) ($cell->v ?? '');
                }

                $rowValues[$colIndex] = $value;
            }

            if ($rowValues !== []) {
                ksort($rowValues);
                $maxCol = max(array_keys($rowValues));
                $normalizedRow = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $normalizedRow[] = $rowValues[$i] ?? '';
                }
                $rows[] = $normalizedRow;
            }
        }

        return $rows;
    }

    private function columnLettersToIndex(string $letters): int
    {
        $index = 0;
        $length = strlen($letters);
        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }
}
