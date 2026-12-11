<?php
declare(strict_types=1);

namespace Eckohaus\GtinSync\Controller\Adminhtml\Import;

use Eckohaus\GtinSync\Model\CatalogImporter;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;

class Upload extends Action
{
    public const ADMIN_RESOURCE = 'Eckohaus_GtinSync::import';

    public function __construct(
        Context $context,
        private readonly CatalogImporter $catalogImporter,
        private readonly Filesystem $filesystem
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        /** @var Session $adminSession */
        $adminSession = $this->_session;

        if (!$this->getRequest()->isPost()) {
            return $this->_redirect('*/*/index');
        }

        $files = $this->getRequest()->getFiles()->toArray();
        $uploaded = $files['gs1_xlsx_file'] ?? null;

        if (!is_array($uploaded) || empty($uploaded['tmp_name']) || (int) ($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->messageManager->addErrorMessage(__('Please select a valid GS1 .xlsx file to upload.'));
            return $this->_redirect('*/*/index');
        }

        $origName = basename((string) ($uploaded['name'] ?? 'gs1_import.xlsx'));
        if (!str_ends_with(strtolower($origName), '.xlsx')) {
            $this->messageManager->addErrorMessage(__('Only .xlsx files are supported.'));
            return $this->_redirect('*/*/index');
        }

        $varDir = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $targetRel = 'gtinsync_uploads/' . uniqid('gs1_', true) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $origName);
        $varDir->create('gtinsync_uploads');
        $targetAbs = $varDir->getAbsolutePath($targetRel);

        if (!move_uploaded_file((string) $uploaded['tmp_name'], $targetAbs)) {
            $this->messageManager->addErrorMessage(__('Failed to move uploaded file into var/gtinsync_uploads.'));
            return $this->_redirect('*/*/index');
        }

        $dryRun = (bool) $this->getRequest()->getPost('dry_run', false);
        $createMissing = (bool) $this->getRequest()->getPost('create_missing', true);
        $overwrite = (bool) $this->getRequest()->getPost('overwrite', true);

        try {
            $summary = $this->catalogImporter->importFile($targetAbs, $dryRun, $createMissing, $overwrite);
            $adminSession->setGtinSyncLastResult($summary);
            $this->messageManager->addSuccessMessage(__(
                'Processed %1 rows (Created: %2, Updated: %3, Skipped No SKU: %4, Errors: %5).',
                $summary['total_rows'],
                $summary['created'],
                $summary['updated'],
                $summary['skipped_no_sku'],
                $summary['errors']
            ));
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Import failed: %1', $e->getMessage()));
        } finally {
            if (is_file($targetAbs)) {
                @unlink($targetAbs);
            }
        }

        return $this->_redirect('*/*/index');
    }
}