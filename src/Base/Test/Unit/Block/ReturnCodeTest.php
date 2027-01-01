<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Block;

use Endroid\QrCode\QrCode;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template\Context;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Urgent\Base\Model\AwbRepository;
use Urgent\Base\Api\Data\AwbInterface;
use Urgent\Base\Block\Order\ReturnCode;
use Urgent\Base\Model\QrCodeFactory;

class ReturnCodeTest extends TestCase
{
    public function testAnOrderWithAReturnCodeGetsItsQrCode(): void
    {
        if (!class_exists(QrCode::class)) {
            $this->markTestSkipped('endroid/qr-code is not installed');
        }

        $order = $this->createMock(Order::class);
        $order->method('getIncrementId')->willReturn('000000123');
        $registry = $this->createMock(Registry::class);
        $registry->method('registry')->willReturn($order);
        $awb = $this->createMock(AwbInterface::class);
        $awb->method('getId')->willReturn(1);
        $awb->method('getReturnCode')->willReturn('RETURN-CODE');
        $repository = $this->createMock(AwbRepository::class);
        $repository->method('getByIncrementId')->willReturn($awb);

        $block = new ReturnCode($this->createMock(Context::class), $registry, $repository, new QrCodeFactory());

        $this->assertSame('RETURN-CODE', $block->getReturnCode());
        try {
            $svg = $block->getQrReturnCode();
        } catch (\Error $e) {
            $this->fail('The order page ends in a PHP error: ' . $e->getMessage());
        }
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('width="220px"', $svg);
    }
}
