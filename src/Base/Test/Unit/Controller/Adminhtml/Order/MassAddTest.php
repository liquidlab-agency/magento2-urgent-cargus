<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Controller\Adminhtml\Order;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Collection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use Magento\Ui\Component\MassAction\Filter;
use PHPUnit\Framework\TestCase;
use Urgent\Base\Controller\Adminhtml\Order\MassAdd;
use Urgent\Base\Exception\OrderNotShippableException;
use Urgent\Base\Model\AddAwbGrid;

class MassAddTest extends TestCase
{
    public function testARefusedOrderDoesNotStopTheOthers(): void
    {
        $held = $this->createMock(Order::class);
        $ready = $this->createMock(Order::class);

        $errors = [];
        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->method('addErrorMessage')->willReturnCallback(
            function ($message) use (&$errors, $messageManager) {
                $errors[] = (string)$message;
                return $messageManager;
            }
        );
        $messageManager->expects($this->once())->method('addSuccessMessage');

        $redirect = $this->createMock(Redirect::class);
        $redirectFactory = $this->createMock(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($redirect);
        $context = $this->createMock(Context::class);
        $context->method('getMessageManager')->willReturn($messageManager);
        $context->method('getResultRedirectFactory')->willReturn($redirectFactory);

        $collection = $this->createMock(Collection::class);
        $collection->method('getItems')->willReturn([$held, $ready]);
        $collection->method('count')->willReturn(2);
        $filter = $this->createMock(Filter::class);
        $filter->method('getCollection')->willReturn($collection);
        $collectionFactory = $this->createMock(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $grid = $this->createMock(AddAwbGrid::class);
        $grid->expects($this->exactly(2))->method('execute')->willReturnCallback(
            function ($order) use ($held) {
                if ($order === $held) {
                    throw new OrderNotShippableException(__('Order 1 is on hold.'));
                }
                return true;
            }
        );

        (new MassAdd($context, $filter, $collectionFactory, $grid))->execute();

        $this->assertSame(['Order 1 is on hold.', '1 order(s) cannot be added.'], $errors);
    }
}
