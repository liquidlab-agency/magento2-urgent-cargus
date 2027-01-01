<?php
/**
 * Created by PHPStorm
 * User: Alexandru Marinescu
 * Date: 25.05.2022
 * Copyright: Tremend Software Consulting
 */
declare(strict_types=1);

namespace Urgent\Base\Controller\Adminhtml\Awb;

use Exception;
use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Ui\Component\MassAction\Filter;
use Urgent\Base\Api\AwbRepositoryInterface;
use Urgent\Base\Api\Data\AwbInterface;
use Urgent\Base\Model\Api\CreateAwb;
use Urgent\Base\Model\OrderShippingCheck;
use Urgent\Base\Model\ResourceModel\Awb\CollectionFactory;

/**
 * Class MassValidate
 *
 * Description class.
 */
class MassValidate extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Urgent_Base::awb_mass_validate';

    /** @var Filter $filter */
    protected Filter $filter;
    /** @var CollectionFactory $collectionFactory */
    protected CollectionFactory $collectionFactory;
    /** @var CreateAwb $_createAwb */
    protected CreateAwb $_createAwb;
    /** @var AwbRepositoryInterface $_awbRepository */
    protected AwbRepositoryInterface $_awbRepository;
    /** @var OrderShippingCheck $_orderShippingCheck */
    private OrderShippingCheck $_orderShippingCheck;

    /**
     * @param Context $context
     * @param Filter $filter
     * @param CollectionFactory $collectionFactory
     * @param CreateAwb $createAwb
     * @param AwbRepositoryInterface $awbRepository
     * @param OrderShippingCheck $orderShippingCheck
     */
    public function __construct(
        Context                $context,
        Filter                 $filter,
        CollectionFactory      $collectionFactory,
        CreateAwb              $createAwb,
        AwbRepositoryInterface $awbRepository,
        OrderShippingCheck     $orderShippingCheck
    ) {
        parent::__construct($context);
        $this->filter = $filter;
        $this->collectionFactory = $collectionFactory;
        $this->_createAwb = $createAwb;
        $this->_awbRepository = $awbRepository;
        $this->_orderShippingCheck = $orderShippingCheck;
    }

    /**
     * Execute action
     *
     * @return Redirect
     * @throws LocalizedException|Exception
     */
    public function execute()
    {
        $collection = $this->filter->getCollection($this->collectionFactory->create());

        /** @var AwbInterface $awb */
        $counter = 0;
        foreach ($this->getShippableAwbs($this->getWaitingAwbs($collection)) as $awb) {
            try {
                $awbData = $this->_createAwb->addAwbData($awb)->execute();
                if (count($awbData) > 0 && isset($awbData[0]['BarCode'])) {
                    $awbData = $awbData[0];
                    $awb->setAwbNo($awbData['BarCode']);
                    $awb->setReturnCode($awbData['ReturnCode'] !== null && $awbData['ReturnCode'] !== '' ?
                        $awbData['ReturnCode'] : null);
                    $awb->setReturnAwb($awbData['ReturnAwb'] !== null && $awbData['ReturnAwb'] !== '' ?
                        $awbData['ReturnAwb'] : null);
                    $this->_awbRepository->save($awb);
                    $counter++;
                }
            } catch (CouldNotSaveException $e) {
                continue;
            }
        }

        $this->messageManager->addSuccessMessage(__('A total of %1 record(s) have been validated.', $counter));

        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        return $resultRedirect->setPath('*/*/');
    }

    /**
     * Keep the AWBs without a number and report how many others were left out
     *
     * @param iterable $collection
     * @return AwbInterface[]
     */
    private function getWaitingAwbs(iterable $collection): array
    {
        $waiting = [];
        $skipped = 0;
        foreach ($collection as $awb) {
            // The page may still list an AWB that was validated after it was loaded.
            if ($awb->getAwbNo() !== null) {
                $skipped++;
                continue;
            }
            $waiting[] = $awb;
        }
        if ($skipped > 0) {
            $this->messageManager->addNoticeMessage(__('%1 AWB(s) already have a number and were skipped.', $skipped));
        }

        return $waiting;
    }

    /**
     * Leave out the AWBs whose order must not be sent to the courier and say why
     *
     * @param AwbInterface[] $awbs
     * @return AwbInterface[]
     */
    private function getShippableAwbs(array $awbs): array
    {
        $shippable = [];
        foreach ($awbs as $awb) {
            $refusalReason = $this->_orderShippingCheck->getRefusalReasonByIncrementId((string)$awb->getOrderId());
            if ($refusalReason !== null) {
                $this->messageManager->addErrorMessage($refusalReason);
                continue;
            }
            $shippable[] = $awb;
        }

        return $shippable;
    }
}
