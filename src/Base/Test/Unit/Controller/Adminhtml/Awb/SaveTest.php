<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Controller\Adminhtml\Awb;

use Magento\Framework\App\Request\Http;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Urgent\Base\Api\AwbRepositoryInterface;
use Urgent\Base\Api\CountyRepositoryInterface;
use Urgent\Base\Api\Data\CountyInterface;
use Urgent\Base\Controller\Adminhtml\Awb\Save;
use Urgent\Base\Model\CityRepository;
use Urgent\Base\Model\Nomenclature\CityFactory;
use Urgent\Base\Model\ResourceModel\Nomenclature\City as CityResource;

class SaveTest extends AwbActionTestCase
{
    public function testATownMissingFromTheListIsSavedAsWritten(): void
    {
        $awb = $this->createAwb(1);

        $this->save($awb, 'Satu Nou', 1);

        $this->assertSame(['Satu Nou', 0], [$awb->getDestinationLocality(), (int)$awb->getLocalityId()]);
    }

    public function testAnAwbIsNotSavedWithoutATown(): void
    {
        $this->expectMessage('addErrorMessage', 'Please select a locality');

        $this->save($this->createAwb(1), '', 0);
    }

    /**
     * Save the edit form for a county whose town list does not have the given town
     */
    private function save($awb, string $town, int $saves): void
    {
        $this->request = $this->createMock(Http::class);
        $this->request->method('getParam')->willReturn(1);
        $this->request->method('getPostValue')->willReturn($this->createFormData($town));

        $repository = $this->createMock(AwbRepositoryInterface::class);
        $repository->method('getById')->willReturn($awb);
        $repository->expects($this->exactly($saves))->method('save')->willReturnArgument(0);

        $county = $this->createMock(CountyInterface::class);
        $county->method('getId')->willReturn(1);
        $county->method('getName')->willReturn('Alba');
        $counties = $this->createMock(CountyRepositoryInterface::class);
        $counties->method('getByName')->willReturn($county);

        try {
            (new Save($this->createContext(), $repository, $counties, $this->createCityRepository()))->execute();
        } catch (\TypeError $e) {
            $this->fail('Saving the AWB ends in a PHP error: ' . $e->getMessage());
        }
    }

    private function createCityRepository(): CityRepository
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        // What the database adapter answers when no row matches.
        $connection->method('fetchRow')->willReturn(false);
        $resource = $this->createMock(CityResource::class);
        $resource->method('getConnection')->willReturn($connection);

        return new CityRepository($resource, $this->createMock(CityFactory::class));
    }

    private function createFormData(string $town): array
    {
        return array_merge(
            array_fill_keys([
                'pickup_location_id', 'recipient_name', 'destination_address', 'recipient_contact',
                'recipient_phone', 'recipient_email', 'zip_code', 'envelope', 'parcel', 'weight', 'length',
                'width', 'height', 'declared_value', 'cash_refunds', 'account_refunds', 'other_repayment',
                'shipping_payer', 'saturday_delivery', 'morning_delivery', 'package_opening',
                'observations', 'content',
            ], '1'),
            [
                'customer_county' => 'Alba',
                'customer_locality' => $town,
                'destination_county' => 'Alba',
                'destination_locality' => $town,
            ]
        );
    }
}
