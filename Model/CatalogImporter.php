<?php
declare(strict_types=1);

namespace Eckohaus\GtinSync\Model;

use Eckohaus\GtinSync\Model\Gs1\MainSheetReader;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

class CatalogImporter
{
public function __construct(
    private readonly MainSheetReader $mainSheetReader,
    private readonly ProductRepositoryInterface $productRepository,
    private readonly ProductInterfaceFactory $productFactory,
    private readonly StoreManagerInterface $storeManager,
    private readonly EavConfig $eavConfig
) {}

public function importFile(
    string $filePath,
    bool $dryRun = false,
    bool $createMissing = true,
    bool $overwrite = true
): array {
    $rows = $this->mainSheetReader->readMainSheet($filePath);
    $hasGtinAttr = (bool) $this->eavConfig->getAttribute('catalog_product', 'gtin')?->getId();
    $hasLiteraryWorkAttr = (bool) $this->eavConfig->getAttribute('catalog_product', 'literary_work')?->getId();
    $defaultWebsiteId = (int) $this->storeManager->getWebsite()->getId();

    $summary = [
        'total_rows' => count($rows),
        'created' => 0,
        'updated' => 0,
        'skipped_no_sku' => 0,
        'skipped_missing' => 0,
        'skipped_no_overwrite' => 0,
        'errors' => 0,
        'logs' => [],
    ];

    foreach ($rows as $rowData) {
        $rowNum = $rowData['row'];
        $sku = (string) $rowData['sku'];
        $gtin = (string) $rowData['gtin'];

        if ($sku === '') {
            $summary['skipped_no_sku']++;
            $summary['logs'][] = sprintf(
                '[NO SKU] Row %d (GTIN %s): No [FOR_INTERNAL_USE_1] Stock Keeping Unit assigned; SKU left blank.',
                $rowNum,
                $gtin !== '' ? $gtin : 'n/a'
            );
            continue;
        }

        try {
            $product = null;
            $exists = true;
            try {
                $product = $this->productRepository->get($sku, false, null, true);
            } catch (NoSuchEntityException) {
                $exists = false;
            }

            if (!$exists) {
                if (!$createMissing) {
                    $summary['skipped_missing']++;
                    $summary['logs'][] = sprintf('[MISSING SKU] Row %d: SKU "%s" not found.', $rowNum, $sku);
                    continue;
                }

                $productName = $rowData['name'] !== '' ? (string) $rowData['name'] : $sku;
                $literaryWorkValue = trim((string) ($rowData['literary_work'] ?? ''));
                if ($literaryWorkValue === '') {
                    $literaryWorkValue = sprintf('%s (%s)', $productName, $sku);
                }

                $product = $this->productFactory->create();
                $product->setSku($sku);
                $product->setTypeId(Type::TYPE_VIRTUAL);
                $product->setAttributeSetId($product->getDefaultAttributeSetId());
                $product->setPrice(0.0);
                $product->setVisibility(Visibility::VISIBILITY_BOTH);
                $product->setWebsiteIds([$defaultWebsiteId > 0 ? $defaultWebsiteId : 1]);
                $product->setName($productName);
                $product->setStatus($rowData['status'] ?: Status::STATUS_DISABLED);
                if ($rowData['description'] !== '') {
                    $product->setDescription($rowData['description']);
                }
                if ($hasGtinAttr && $gtin !== '') {
                    $product->setData('gtin', $gtin);
                }
                if ($hasLiteraryWorkAttr) {
                    $product->setData('literary_work', $literaryWorkValue);
                }

                if ($dryRun) {
                    $summary['created']++;
                    $summary['logs'][] = sprintf(
                        '[DRY-RUN CREATE] Row %d: Virtual SKU "%s" (status=%s, gtin=%s)',
                        $rowNum,
                        $sku,
                        $product->getStatus() === Status::STATUS_ENABLED ? 'ENABLED' : 'DISABLED',
                        $gtin
                    );
                    continue;
                }

                $this->productRepository->save($product);
                $summary['created']++;
                $summary['logs'][] = sprintf('[CREATED] Row %d: Virtual SKU "%s" -> GTIN %s', $rowNum, $sku, $gtin);
                continue;
            }

            if (!$overwrite) {
                $summary['skipped_no_overwrite']++;
                $summary['logs'][] = sprintf('[SKIPPED] Row %d: SKU "%s" exists and overwrite is off.', $rowNum, $sku);
                continue;
            }

            if ($rowData['name'] !== '') {
                $product->setName($rowData['name']);
            }
            if ($rowData['description'] !== '') {
                $product->setDescription($rowData['description']);
            }
            $product->setStatus((int) $rowData['status']);
            if ($hasGtinAttr && $gtin !== '') {
                $product->setData('gtin', $gtin);
            }
            if ($hasLiteraryWorkAttr) {
                $existingLiteraryWork = trim((string) $product->getData('literary_work'));
                if ($existingLiteraryWork === '') {
                    $currentName = (string) ($product->getName() ?: $sku);
                    $product->setData('literary_work', sprintf('%s (%s)', $currentName, $sku));
                }
            }

            if ($dryRun) {
                $summary['updated']++;
                $summary['logs'][] = sprintf(
                    '[DRY-RUN UPDATE] Row %d: SKU "%s" -> GTIN %s (status=%s)',
                    $rowNum,
                    $sku,
                    $gtin,
                    (int) $rowData['status'] === Status::STATUS_ENABLED ? 'ENABLED' : 'DISABLED'
                );
                continue;
            }

            $this->productRepository->save($product);
            $summary['updated']++;
            $summary['logs'][] = sprintf('[UPDATED] Row %d: SKU "%s" -> GTIN %s', $rowNum, $sku, $gtin);
        } catch (\Throwable $e) {
            $summary['errors']++;
            $summary['logs'][] = sprintf('[ERROR] Row %d (SKU "%s"): %s', $rowNum, $sku, $e->getMessage());
        }
    }

    return $summary;
}
}
