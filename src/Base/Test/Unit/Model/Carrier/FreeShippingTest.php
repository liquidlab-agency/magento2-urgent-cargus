<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Model\Carrier;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\Method;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Quote\Model\Quote\Item;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Rate\Result;
use Magento\Shipping\Model\Rate\ResultFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use TypeError;
use Urgent\Base\Model\Api\ShippingCalculation;
use Urgent\Base\Model\Helper\CurrencyConverter;
use Urgent\Cargus\Model\Carrier\Cargus;
use Urgent\CargusShipGo\Model\Carrier\ShipAndGo;

/**
 * Both carriers charge nothing when a cart price rule grants free shipping
 */
class FreeShippingTest extends TestCase
{
    /** @var float|null the price given to the offered rate */
    private ?float $price = null;

    /**
     * @param string $carrier
     * @param mixed $requestFlag
     * @param array<bool> $itemFlags
     * @param float $expected
     */
    #[DataProvider('requests')]
    public function testPrice(string $carrier, $requestFlag, array $itemFlags, float $expected): void
    {
        $items = [];
        foreach ($itemFlags as $flag) {
            $product = $this->createMock(Product::class);
            $product->method('isVirtual')->willReturn(false);
            $item = $this->getMockBuilder(Item::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['getProduct', 'getParentItem'])
                ->getMock();
            $item->method('getProduct')->willReturn($product);
            $item->setData('free_shipping', $flag);
            $items[] = $item;
        }

        $request = new RateRequest(['all_items' => $items, 'free_shipping' => $requestFlag]);

        $this->createCarrier($carrier)->collectRates($request);

        $this->assertSame($expected, $this->price);
    }

    public function testAFailingLivePriceOnlyHidesTheMethod(): void
    {
        $calculation = $this->createMock(ShippingCalculation::class);
        $calculation->method('execute')->willThrowException(new TypeError('broken address'));
        $carrier = $this->createCarrier(Cargus::class, ['price_dynamic' => '1'], $calculation);

        try {
            $result = $carrier->collectRates(new RateRequest(['all_items' => []]));
        } catch (TypeError $e) {
            $this->fail('The cart ends in an error: ' . $e->getMessage());
        }

        $this->assertFalse($result);
    }

    public static function requests(): array
    {
        $cases = [];
        foreach ([Cargus::class, ShipAndGo::class] as $carrier) {
            $name = $carrier === Cargus::class ? 'Cargus' : 'Ship & Go';
            $cases += [
                $name . ', no rule' => [$carrier, 0, [false, false], 19.99],
                $name . ', free address' => [$carrier, 1, [false, false], 0.0],
                $name . ', every item free' => [$carrier, 0, [true, true], 0.0],
                $name . ', one item free' => [$carrier, 0, [true, false], 19.99],
            ];
        }

        return $cases;
    }

    private function createCarrier(
        string $class,
        array $settings = [],
        ?ShippingCalculation $calculation = null
    ): AbstractCarrier {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $settings += ['price' => '19.99'];
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => $settings[substr($path, strrpos($path, '/') + 1)] ?? null
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => str_ends_with($path, '/active')
        );

        $method = $this->createMock(Method::class);
        $method->method('__call')->willReturnSelf();
        $method->method('setPrice')->willReturnCallback(function ($price) use ($method) {
            $this->price = (float)$price;
            return $method;
        });
        $methodFactory = $this->createMock(MethodFactory::class);
        $methodFactory->method('create')->willReturn($method);
        $resultFactory = $this->createMock(ResultFactory::class);
        $resultFactory->method('create')->willReturn($this->createMock(Result::class));

        $arguments = [
            $scopeConfig,
            $this->createMock(ErrorFactory::class),
            $this->createMock(LoggerInterface::class),
            $resultFactory,
            $methodFactory,
        ];
        if ($class === Cargus::class) {
            $store = $this->createMock(Store::class);
            $store->method('getCurrentCurrencyCode')->willReturn('RON');
            $storeManager = $this->createMock(StoreManagerInterface::class);
            $storeManager->method('getStore')->willReturn($store);
            array_push(
                $arguments,
                $calculation ?? $this->createMock(ShippingCalculation::class),
                $storeManager,
                $this->createMock(CurrencyConverter::class)
            );
        }

        return new $class(...$arguments);
    }
}
