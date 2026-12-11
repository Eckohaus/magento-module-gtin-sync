<?php
declare(strict_types=1);

namespace Eckohaus\GtinSync\Controller\Adminhtml\Import;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action
{
    public const ADMIN_RESOURCE = 'Eckohaus_GtinSync::import';

    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Eckohaus_GtinSync::import');
        $resultPage->getConfig()->getTitle()->prepend(__('GS1 GTIN-13 .xlsx Import'));
        return $resultPage;
    }
}