<?php
declare(strict_types=1);

namespace Eckohaus\GtinSync\Console\Command;

use Eckohaus\GtinSync\Model\GtinValidator;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use SplFileObject;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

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
            ->setDescription('Validate and sync product GTINs from a CSV export (e.g. Google Sheet Plain Text export)')
            ->addOption(
                self::OPTION_FILE,
                null,
                InputOption::VALUE_REQUIRED,
                'Path to CSV file with sku,gtin columns'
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

        $file = new SplFileObject($filePath, 'r');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);

        $lineNum = 0;
        $updated = 0;
        $errors = 0;

        foreach ($file as $row) {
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
}
