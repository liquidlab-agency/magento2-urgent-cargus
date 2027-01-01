<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use Urgent\Base\Model\Config\Source\Payer;

/**
 * What the courier collects, and from whom, for an order added to the AWB grid
 */
class AddAwbGridPaymentTest extends AddAwbGridTestCase
{
    /**
     * @param array $order order values
     * @param int $configuredPayer
     * @param float $collect
     * @param int $payer
     * @param float $declared
     */
    #[DataProvider('orders')]
    public function testAmountToCollect(
        array $order,
        int $configuredPayer,
        float $collect,
        int $payer,
        float $declared
    ): void {
        $this->configuredPayer = $configuredPayer;

        $this->assertTrue($this->createAwbGrid()->execute($this->createOrder($order)));

        $this->assertEquals(
            ['collect' => $collect, 'payer' => $payer, 'declared' => $declared],
            [
                'collect' => (float)$this->saved->getCashRefunds(),
                'payer' => (int)$this->saved->getShippingPayer(),
                'declared' => (float)$this->saved->getDeclaredValue(),
            ]
        );
    }

    public static function orders(): array
    {
        $paid = ['paymentMethod' => 'card_gateway', 'totalDue' => 0.0];

        return [
            'paid by card' => [$paid, Payer::SENDER, 0, Payer::SENDER, 120],
            'paid by card, recipient configured as payer' => [$paid, Payer::CONSIGNEE, 0, Payer::SENDER, 120],
            'part paid by another method' => [
                ['paymentMethod' => 'banktransfer', 'totalDue' => 50.0], Payer::SENDER, 50, Payer::SENDER, 120,
            ],
            'part paid, recipient pays shipping' => [
                ['paymentMethod' => 'banktransfer', 'totalDue' => 50.0], Payer::CONSIGNEE, 30, Payer::CONSIGNEE, 100,
            ],
            'less than the shipping cost still due' => [
                ['paymentMethod' => 'banktransfer', 'totalDue' => 5.0], Payer::CONSIGNEE, 5, Payer::SENDER, 120,
            ],
            'cash on delivery' => [[], Payer::SENDER, 120, Payer::SENDER, 120],
            'cash on delivery, already invoiced' => [['totalDue' => 0.0], Payer::SENDER, 120, Payer::SENDER, 120],
            'cash on delivery, recipient pays shipping' => [[], Payer::CONSIGNEE, 100, Payer::CONSIGNEE, 100],
            'free delivery, recipient configured as payer' => [
                ['shippingAmount' => '0.0000', 'grandTotal' => 100.0], Payer::CONSIGNEE, 100, Payer::SENDER, 100,
            ],
        ];
    }

    public function testTotalsReadFromTheDatabaseAsTextAreAccepted(): void
    {
        $order = $this->createOrder(['grandTotal' => '120.0000']);

        try {
            $this->createAwbGrid()->execute($order);
        } catch (\TypeError $e) {
            $this->fail('Adding the order ends in a PHP error: ' . $e->getMessage());
        }

        $this->assertSame(120.0, (float)$this->saved->getDeclaredValue());
    }

    public function testShippingMethodSettingIsReadForTheOrderStore(): void
    {
        $this->scopeValues = [
            'carriers/cargus/specific_payment@2' => 'banktransfer,checkmo',
        ];

        $this->createAwbGrid()->execute($this->createOrder(['paymentMethod' => 'checkmo']));

        $this->assertSame(0.0, (float)$this->saved->getCashRefunds());
        $this->assertSame(Payer::SENDER, (int)$this->saved->getShippingPayer());
    }
}
