<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Model\Context as ModelContext;
use Magento\Framework\Registry;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\OrderFactory;
use Magento\Sales\Model\OrderRepository;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Urgent\Base\Model\AwbRepository;
use Urgent\Base\Api\CountyRepositoryInterface;
use Urgent\Base\Api\Data\AwbInterfaceFactory;
use Urgent\Base\Logger\Logger;
use Urgent\Base\Model\AddAwbGrid;
use Urgent\Base\Model\Awb;
use Urgent\Base\Model\Config\Config;
use Urgent\Base\Model\Config\Source\Payer;
use Urgent\Base\Model\Helper\Diacritics;
use Urgent\Base\Model\Helper\PrepareData;
use Urgent\Base\Model\OrderShippingCheck;
use Urgent\Base\Model\ResourceModel\Awb as AwbResource;

/**
 * Builds an order, adds it to the AWB grid and hands back the saved row
 */
abstract class AddAwbGridTestCase extends TestCase
{
    /** @var int the configured shipping payer */
    protected int $configuredPayer = Payer::SENDER;

    /** @var array<string, string> scope config values, keyed "path" or "path@store" */
    protected array $scopeValues = [];

    /** @var Awb|null the row the grid saved */
    protected ?Awb $saved = null;

    /**
     * An order that can be shipped, cash on delivery unless told otherwise
     *
     * @param array $values grandTotal, totalDue, shippingAmount, paymentMethod, state, canShip, hasShipments
     * @return Order&MockObject
     */
    protected function createOrder(array $values = []): Order
    {
        $values += [
            'grandTotal' => '120.0000',
            'totalDue' => 120.0,
            'shippingAmount' => '20.0000',
            'paymentMethod' => 'cashondelivery',
            'state' => Order::STATE_NEW,
            'canShip' => true,
            'hasShipments' => false,
        ];

        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($values['paymentMethod']);
        $address = $this->createMock(Address::class);
        $address->method('getStreet')->willReturn(['Strada 1']);
        $address->method('getRegion')->willReturn('Cluj');
        $address->method('getCity')->willReturn('Cluj-Napoca');
        $address->method('getFirstname')->willReturn('Ana');
        $address->method('getLastname')->willReturn('Pop');

        $order = $this->createMock(Order::class);
        $order->method('getIncrementId')->willReturn('000000123');
        $order->method('getStoreId')->willReturn(2);
        $order->method('getState')->willReturn($values['state']);
        $order->method('canShip')->willReturn($values['canShip']);
        $order->method('hasShipments')->willReturn($values['hasShipments']);
        $order->method('getOrderCurrencyCode')->willReturn('RON');
        $order->method('getGrandTotal')->willReturn($values['grandTotal']);
        $order->method('getTotalDue')->willReturn($values['totalDue']);
        $order->method('getShippingAmount')->willReturn($values['shippingAmount']);
        $order->method('getShippingTaxAmount')->willReturn('0.0000');
        $order->method('getShippingMethod')->willReturn('cargus_cargus');
        $order->method('getPayment')->willReturn($payment);
        $order->method('getShippingAddress')->willReturn($address);
        $order->method('getItems')->willReturn([]);
        $order->method('getWeight')->willReturn('1.0000');

        return $order;
    }

    protected function createAwbGrid(): AddAwbGrid
    {
        $resource = $this->createMock(AwbResource::class);
        $resource->method('getIdFieldName')->willReturn('id');
        $awb = new Awb($this->createMock(ModelContext::class), $this->createMock(Registry::class), $resource);
        $awbFactory = $this->createMock(AwbInterfaceFactory::class);
        $awbFactory->method('create')->willReturn($awb);

        $repository = $this->createMock(AwbRepository::class);
        $repository->method('getByAwbOrderId')->willThrowException(new NoSuchEntityException());
        $repository->method('save')->willReturnCallback(function ($row) {
            $this->saved = $row;
            return $row;
        });

        $config = $this->createMock(Config::class);
        $config->method('getGeneralPayer')->willReturnCallback(fn (): int => $this->configuredPayer);
        $config->method('getGeneralInsurance')->willReturn(true);
        $config->method('getGeneralLiftingPoint')->willReturn(5);
        $config->method('getGeneralRepayment')->willReturn(0);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn ($path, $scope = null, $store = null) => $this->scopeValues[$path . '@' . $store]
                ?? $this->scopeValues[$path]
                ?? null
        );

        return new AddAwbGrid(
            $awbFactory,
            $repository,
            $this->createMock(OrderRepository::class),
            $config,
            $this->createMock(StoreManagerInterface::class),
            $scopeConfig,
            $this->createMock(Logger::class),
            new Diacritics(),
            $this->createMock(CountyRepositoryInterface::class),
            $this->createMock(ResourceConnection::class),
            $this->createMock(PrepareData::class),
            new OrderShippingCheck($this->createMock(OrderFactory::class))
        );
    }
}
