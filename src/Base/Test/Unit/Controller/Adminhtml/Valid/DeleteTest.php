<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Controller\Adminhtml\Valid;

use Urgent\Base\Api\AwbRepositoryInterface;
use Urgent\Base\Controller\Adminhtml\Valid\Delete;
use Urgent\Base\Controller\Adminhtml\Valid\MassDelete;
use Urgent\Base\Model\Api\RemoveAwb;
use Urgent\Base\Test\Unit\Controller\Adminhtml\Awb\AwbActionTestCase;

class DeleteTest extends AwbActionTestCase
{
    public function testCancellingNeedsTheDeletePermission(): void
    {
        $this->assertSame('Urgent_Base::awb_valid_delete', Delete::ADMIN_RESOURCE);
    }

    public function testCancelledAwbKeepsNoReturnCodes(): void
    {
        $awb = $this->createValidatedAwb();

        (new Delete($this->createContext(), $this->createRepository($awb), $this->createRemoveAwb()))->execute();

        $this->assertSame([null, null, null], [$awb->getAwbNo(), $awb->getReturnCode(), $awb->getReturnAwb()]);
    }

    public function testMassCancelledAwbKeepsNoReturnCodes(): void
    {
        $awb = $this->createValidatedAwb();

        (new MassDelete(
            $this->createContext(),
            $this->createFilter([$awb]),
            $this->createCollectionFactory(),
            $this->createRepository($awb),
            $this->createRemoveAwb()
        ))->execute();

        $this->assertSame([null, null, null], [$awb->getAwbNo(), $awb->getReturnCode(), $awb->getReturnAwb()]);
    }

    private function createValidatedAwb()
    {
        $awb = $this->createAwb(1, '2000000001', 'RETURN-CODE');
        $awb->setData('return_awb', '3000000001');

        return $awb;
    }

    private function createRepository($awb): AwbRepositoryInterface
    {
        $repository = $this->createMock(AwbRepositoryInterface::class);
        $repository->method('getById')->willReturn($awb);
        $repository->expects($this->once())->method('save')->willReturnArgument(0);

        return $repository;
    }

    private function createRemoveAwb(): RemoveAwb
    {
        $removeAwb = $this->createMock(RemoveAwb::class);
        $removeAwb->method('setAwb')->willReturnSelf();
        $removeAwb->method('execute')->willReturn(true);

        return $removeAwb;
    }
}
