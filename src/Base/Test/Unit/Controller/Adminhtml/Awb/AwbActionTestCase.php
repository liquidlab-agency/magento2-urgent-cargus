<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Controller\Adminhtml\Awb;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Model\Context as ModelContext;
use Magento\Framework\Registry;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use Magento\Ui\Component\MassAction\Filter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Urgent\Base\Model\Awb;
use Urgent\Base\Model\OrderShippingCheck;
use Urgent\Base\Model\ResourceModel\Awb as AwbResource;
use Urgent\Base\Model\ResourceModel\Awb\Collection;
use Urgent\Base\Model\ResourceModel\Awb\CollectionFactory;

abstract class AwbActionTestCase extends TestCase
{
    /**
     * @var ManagerInterface&MockObject
     */
    protected MockObject $messageManager;

    /**
     * @var RequestInterface&MockObject
     */
    protected MockObject $request;

    /**
     * @var Redirect&MockObject
     */
    protected MockObject $redirect;

    protected function setUp(): void
    {
        $this->messageManager = $this->createMock(ManagerInterface::class);
        $this->request = $this->createMock(RequestInterface::class);
        $this->redirect = $this->createMock(Redirect::class);
        $this->redirect->method('setPath')->willReturnSelf();
    }

    protected function createContext(): Context
    {
        $resultFactory = $this->createMock(ResultFactory::class);
        $resultFactory->method('create')->willReturn($this->redirect);
        $redirectFactory = $this->createMock(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($this->redirect);

        $context = $this->createMock(Context::class);
        $context->method('getMessageManager')->willReturn($this->messageManager);
        $context->method('getRequest')->willReturn($this->request);
        $context->method('getResultFactory')->willReturn($resultFactory);
        $context->method('getResultRedirectFactory')->willReturn($redirectFactory);

        return $context;
    }

    /**
     * The real order check over stubbed orders
     *
     * @param array<string, string> $states state per order number; any other order is new
     */
    protected function createOrderShippingCheck(array $states = []): OrderShippingCheck
    {
        $factory = $this->createMock(OrderFactory::class);
        $factory->method('create')->willReturnCallback(function () use ($states): Order {
            $order = $this->createMock(Order::class);
            $order->method('loadByIncrementId')->willReturnCallback(function ($number) use ($order, $states) {
                $order->method('getIncrementId')->willReturn($number);
                $order->method('getEntityId')->willReturn(1);
                $order->method('getState')->willReturn($states[$number] ?? Order::STATE_NEW);
                $order->method('canShip')->willReturn(true);

                return $order;
            });

            return $order;
        });

        return new OrderShippingCheck($factory);
    }

    protected function createAwb(int $id, ?string $awbNo = null, ?string $returnCode = null): Awb
    {
        $resource = $this->createMock(AwbResource::class);
        $resource->method('getIdFieldName')->willReturn('id');

        return new Awb(
            $this->createMock(ModelContext::class),
            $this->createMock(Registry::class),
            $resource,
            null,
            ['id' => $id, 'order_id' => 'ORDER-' . $id, 'awb_no' => $awbNo, 'return_code' => $returnCode]
        );
    }

    /**
     * Mass action filter that hands the given AWBs to the controller
     *
     * @param Awb[] $awbs
     * @return Filter&MockObject
     */
    protected function createFilter(array $awbs): Filter
    {
        $filter = $this->createMock(Filter::class);
        $filter->method('getCollection')->willReturn($awbs);

        return $filter;
    }

    /**
     * Factory for the collection the filter receives
     *
     * @return CollectionFactory&MockObject
     */
    protected function createCollectionFactory(): CollectionFactory
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($this->createMock(Collection::class));

        return $factory;
    }

    /**
     * Expect one message of the given kind with exactly this text
     */
    protected function expectMessage(string $method, string $text): void
    {
        $this->messageManager->expects($this->once())->method($method)->with(
            $this->callback(static fn ($message): bool => (string) $message === $text)
        );
    }
}
