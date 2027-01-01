<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Controller\Adminhtml\Awb;

use Urgent\Base\Api\AwbRepositoryInterface;
use Urgent\Base\Controller\Adminhtml\Awb\Validate;
use Urgent\Base\Model\Api\CreateAwb;

class ValidateTest extends AwbActionTestCase
{
    public function testValidatedAwbIsNotSentAgain(): void
    {
        $awb = $this->createAwb(2, '1000000002', 'OLD');
        $createAwb = $this->createMock(CreateAwb::class);
        $createAwb->expects($this->never())->method('addAwbData');
        $createAwb->expects($this->never())->method('execute');
        $repository = $this->createMock(AwbRepositoryInterface::class);
        $repository->method('getById')->willReturn($awb);
        $repository->expects($this->never())->method('save');
        $this->messageManager->expects($this->never())->method('addSuccessMessage');
        $this->expectMessage('addErrorMessage', 'This AWB is already validated.');
        $this->redirect->expects($this->once())->method('setPath')->with('*/*/');

        (new Validate($this->createContext(), $repository, $createAwb, $this->createOrderShippingCheck()))->execute();

        $this->assertSame('1000000002', $awb->getAwbNo());
        $this->assertSame('OLD', $awb->getReturnCode());
    }

    public function testWaitingAwbIsValidated(): void
    {
        $awb = $this->createAwb(1);
        $createAwb = $this->createMock(CreateAwb::class);
        $createAwb->expects($this->once())->method('addAwbData')->with($awb)->willReturnSelf();
        $createAwb->method('execute')->willReturn(
            [['BarCode' => '2000000001', 'ReturnCode' => '', 'ReturnAwb' => '']]
        );
        $repository = $this->createMock(AwbRepositoryInterface::class);
        $repository->method('getById')->willReturn($awb);
        $repository->expects($this->once())->method('save')->with($awb)->willReturnArgument(0);
        $this->messageManager->expects($this->never())->method('addErrorMessage');
        $this->expectMessage('addSuccessMessage', 'You validated the AWB.');

        (new Validate($this->createContext(), $repository, $createAwb, $this->createOrderShippingCheck()))->execute();

        $this->assertSame('2000000001', $awb->getAwbNo());
    }

    public function testAwbOfAHeldOrderIsNotSent(): void
    {
        $createAwb = $this->createMock(CreateAwb::class);
        $createAwb->expects($this->never())->method('execute');
        $createAwb->method('addAwbData')->willReturnSelf();
        $repository = $this->createMock(AwbRepositoryInterface::class);
        $repository->method('getById')->willReturn($this->createAwb(1));
        $repository->expects($this->never())->method('save');
        $this->expectMessage('addErrorMessage', 'Order ORDER-1 is on hold, so it cannot be sent to Cargus.');

        $check = $this->createOrderShippingCheck(['ORDER-1' => 'holded']);

        (new Validate($this->createContext(), $repository, $createAwb, $check))->execute();
    }
}
