<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Model\Api;

use Urgent\Base\Api\Data\AwbInterface;
use Urgent\Base\Model\Api\RemoveAwb;

class RemoveAwbTest extends ApiClientTestCase
{
    public function testCancelNamesTheShipmentInTheRequestAddress(): void
    {
        $this->assertTrue($this->cancel());
        $this->assertSame([['DELETE', 'https://cargus.test/api/Awbs?barCode=2000000001']], $this->calls);
    }

    public function testARefusedCancelIsNotReportedAsDone(): void
    {
        $this->answer = 'false';

        $this->assertFalse($this->cancel());
    }

    private function cancel(): bool
    {
        $awb = $this->createMock(AwbInterface::class);
        $awb->method('getAwbNo')->willReturn('2000000001');
        $client = new RemoveAwb(
            ...$this->createClientArguments(),
            ...[$this->createProductMetadata(), $this->createCurl(), $this->createDataObjectFactory()]
        );

        try {
            return $client->setAwb($awb)->execute();
        } catch (\Error $e) {
            $this->fail('Cancelling ends in a PHP error: ' . $e->getMessage());
        }
    }
}
