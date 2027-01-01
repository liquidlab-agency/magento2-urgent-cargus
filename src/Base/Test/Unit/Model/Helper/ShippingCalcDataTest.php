<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Model\Helper;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\ResourceConnection;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Urgent\Base\Api\CityRepositoryInterface;
use Urgent\Base\Api\CountyRepositoryInterface;
use Urgent\Base\Logger\Logger;
use Urgent\Base\Model\Config\Config;
use Urgent\Base\Api\Data\CountyInterface;
use Urgent\Base\Model\Helper\Diacritics;
use Urgent\Base\Model\Helper\PrepareData;

class ShippingCalcDataTest extends TestCase
{
    /**
     * An address as the database returns it must not end in a PHP error
     *
     * @param string|null $regionId
     * @param string|null $city
     */
    #[DataProvider('addresses')]
    public function testAddressValuesFromTheDatabaseAreAccepted(?string $regionId, ?string $city): void
    {
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getRegionId', 'getRegion', 'getCity'])
            ->getMock();
        $address->method('getRegionId')->willReturn($regionId);
        $address->method('getRegion')->willReturn('Cluj');
        $address->method('getCity')->willReturn($city);

        $quote = $this->createMock(Quote::class);
        $quote->method('getShippingAddress')->willReturn($address);
        $quotes = $this->createMock(CartRepositoryInterface::class);
        $quotes->method('get')->willReturn($quote);

        $session = $this->getMockBuilder(CheckoutSession::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getQuoteId'])
            ->getMock();
        $session->method('getQuoteId')->willReturn('5');

        $county = $this->createMock(CountyInterface::class);
        $county->method('getId')->willReturn('12');
        $counties = $this->createMock(CountyRepositoryInterface::class);
        $counties->method('getByRegionId')->willReturn($county);

        $prepareData = new PrepareData(
            $this->createMock(Logger::class),
            $this->createMock(Config::class),
            $this->createMock(StoreManagerInterface::class),
            $session,
            $quotes,
            $counties,
            $this->createMock(CityRepositoryInterface::class),
            new Diacritics(),
            $this->createMock(ResourceConnection::class)
        );

        try {
            $data = $prepareData->shippingCalcData();
        } catch (\TypeError $e) {
            $this->fail('The price request ends in a PHP error: ' . $e->getMessage());
        }

        $this->assertSame([], $data);
    }

    public static function addresses(): array
    {
        return [
            'region id as string' => ['279', ''],
            'city not filled in' => [null, null],
            'region id as string, no city' => ['279', null],
        ];
    }
}
