<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Controller\Adminhtml\Awb;

use Urgent\Base\Api\AwbRepositoryInterface;
use Urgent\Base\Controller\Adminhtml\Awb\MassDelete;
use Urgent\Base\Model\Awb;

class MassDeleteTest extends AwbActionTestCase
{
    /**
     * @var Awb[]
     */
    private array $deleted = [];

    public function testValidatedAwbIsSkippedAndCounted(): void
    {
        $waiting = $this->createAwb(1);
        $validated = $this->createAwb(2, '1000000002');
        $this->expectMessage('addNoticeMessage', '1 AWB(s) already have a number and were skipped.');
        $this->expectMessage('addSuccessMessage', 'A total of 1 record(s) have been deleted.');

        $this->execute([$waiting, $validated]);

        $this->assertSame([$waiting], $this->deleted);
    }

    public function testNoNoticeWhenEveryAwbIsWaiting(): void
    {
        $awbs = [$this->createAwb(1), $this->createAwb(2)];
        $this->messageManager->expects($this->never())->method('addNoticeMessage');
        $this->expectMessage('addSuccessMessage', 'A total of 2 record(s) have been deleted.');

        $this->execute($awbs);

        $this->assertSame($awbs, $this->deleted);
    }

    /**
     * Run the action and record what it deletes
     *
     * @param Awb[] $awbs
     */
    private function execute(array $awbs): void
    {
        $repository = $this->createMock(AwbRepositoryInterface::class);
        $repository->method('delete')->willReturnCallback(function ($awb): bool {
            $this->deleted[] = $awb;
            return true;
        });

        $action = new MassDelete(
            $this->createContext(),
            $this->createFilter($awbs),
            $this->createCollectionFactory(),
            $repository
        );
        $action->execute();
    }
}
