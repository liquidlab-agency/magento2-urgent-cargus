<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Orders that are not ready to leave the shop are not added to the AWB grid
 */
class AddAwbGridRefusalTest extends AddAwbGridTestCase
{
    #[DataProvider('refusedOrders')]
    public function testOrderIsRefusedWithTheReason(array $order, string $reason): void
    {
        $message = null;
        try {
            $this->createAwbGrid()->execute($this->createOrder($order));
        } catch (LocalizedException $e) {
            $message = $e->getMessage();
        }

        $this->assertNull($this->saved, 'No AWB row may be saved');
        $this->assertSame($reason, $message);
    }

    public static function refusedOrders(): array
    {
        return [
            'on hold' => [
                ['state' => 'holded', 'canShip' => false],
                'Order 000000123 is on hold, so it cannot be sent to Cargus.',
            ],
            'canceled' => [
                ['state' => 'canceled', 'canShip' => false],
                'Order 000000123 is canceled, so it cannot be sent to Cargus.',
            ],
            'closed' => [
                ['state' => 'closed', 'canShip' => false],
                'Order 000000123 is closed, so it cannot be sent to Cargus.',
            ],
            'payment review' => [
                ['state' => 'payment_review', 'canShip' => false],
                'Order 000000123 is in payment review, so it cannot be sent to Cargus.',
            ],
            'shipping blocked in another state' => [
                ['state' => 'processing', 'canShip' => false],
                'Order 000000123 cannot be shipped, so it cannot be sent to Cargus.',
            ],
        ];
    }

    public function testShippedOrderIsStillAdded(): void
    {
        $order = $this->createOrder(['state' => 'complete', 'canShip' => false, 'hasShipments' => true]);

        $this->assertTrue($this->createAwbGrid()->execute($order));
        $this->assertNotNull($this->saved);
    }
}
