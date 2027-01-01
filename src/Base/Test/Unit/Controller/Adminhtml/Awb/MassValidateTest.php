<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Controller\Adminhtml\Awb;

use Urgent\Base\Api\AwbRepositoryInterface;
use Urgent\Base\Controller\Adminhtml\Awb\MassValidate;
use Urgent\Base\Model\Api\CreateAwb;
use Urgent\Base\Model\Awb;

class MassValidateTest extends AwbActionTestCase
{
    private const NEW_AWB = ['BarCode' => '2000000001', 'ReturnCode' => 'NEW', 'ReturnAwb' => ''];

    /**
     * @var Awb[]
     */
    private array $sent = [];

    /**
     * @var Awb[]
     */
    private array $saved = [];

    public function testValidatedAwbIsNeitherSentNorOverwritten(): void
    {
        $waiting = $this->createAwb(1);
        $validated = $this->createAwb(2, '1000000002', 'OLD');
        $this->expectMessage('addNoticeMessage', '1 AWB(s) already have a number and were skipped.');
        $this->expectMessage('addSuccessMessage', 'A total of 1 record(s) have been validated.');

        $this->execute([$waiting, $validated]);

        $this->assertSame('1000000002', $validated->getAwbNo());
        $this->assertSame('OLD', $validated->getReturnCode());
        $this->assertSame([$waiting], $this->sent);
        $this->assertSame([$waiting], $this->saved);
        $this->assertSame('2000000001', $waiting->getAwbNo());
    }

    public function testNoNoticeWhenEveryAwbIsWaiting(): void
    {
        $awbs = [$this->createAwb(1), $this->createAwb(2)];
        $this->messageManager->expects($this->never())->method('addNoticeMessage');
        $this->expectMessage('addSuccessMessage', 'A total of 2 record(s) have been validated.');

        $this->execute($awbs);

        $this->assertSame($awbs, $this->saved);
    }

    public function testAwbOfACanceledOrderIsNotSent(): void
    {
        $canceled = $this->createAwb(1);
        $waiting = $this->createAwb(2);
        $this->expectMessage('addErrorMessage', 'Order ORDER-1 is canceled, so it cannot be sent to Cargus.');
        $this->expectMessage('addSuccessMessage', 'A total of 1 record(s) have been validated.');

        $this->execute([$canceled, $waiting], ['ORDER-1' => 'canceled']);

        $this->assertSame([$waiting], $this->sent);
        $this->assertNull($canceled->getAwbNo());
    }

    /**
     * Run the action and record what it sends to the courier and saves
     *
     * @param Awb[] $awbs
     * @param array<string, string> $orderStates
     */
    private function execute(array $awbs, array $orderStates = []): void
    {
        $createAwb = $this->createMock(CreateAwb::class);
        $createAwb->method('addAwbData')->willReturnCallback(function ($awb) use ($createAwb) {
            $this->sent[] = $awb;
            return $createAwb;
        });
        $createAwb->method('execute')->willReturn([self::NEW_AWB]);
        $repository = $this->createMock(AwbRepositoryInterface::class);
        $repository->method('save')->willReturnCallback(function ($awb) {
            $this->saved[] = $awb;
            return $awb;
        });

        $action = new MassValidate(
            $this->createContext(),
            $this->createFilter($awbs),
            $this->createCollectionFactory(),
            $createAwb,
            $repository,
            $this->createOrderShippingCheck($orderStates)
        );
        $action->execute();
    }
}
