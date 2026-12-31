<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Ui\Component\DataProvider;

use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Select\SelectRenderer;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\MassAction\Filter;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Urgent\Base\Model\ResourceModel\Awb as AwbResource;
use Urgent\Base\Model\ResourceModel\Awb\Collection;
use Urgent\Base\Model\ResourceModel\Awb\CollectionFactory;
use Urgent\Base\Ui\Component\DataProvider\WaitingDataProvider;

class WaitingDataProviderTest extends TestCase
{
    private const WAITING_CONDITION = '`awb_no` IS NULL';

    /**
     * @var Select[] Selects whose ids were fetched
     */
    private array $idSelects = [];

    public function testIdsAreLimitedToWaitingAwbsWithoutGetData(): void
    {
        $provider = $this->createProvider();

        $provider->getAllIds();

        $this->assertStringContainsString(self::WAITING_CONDITION, $this->where($this->idSelects[0]));
    }

    public function testSelectAllInAMassActionReadsWaitingAwbsOnly(): void
    {
        $context = $this->createMock(ContextInterface::class);
        $context->method('getDataProvider')->willReturn($this->createProvider());
        $component = $this->createMock(UiComponentInterface::class);
        $component->method('getContext')->willReturn($context);
        $component->method('getChildComponents')->willReturn([]);
        $componentFactory = $this->createMock(UiComponentFactory::class);
        $componentFactory->method('create')->willReturn($component);
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key): ?string => [
                'namespace' => 'urgentcargus_awb_listing',
                Filter::EXCLUDED_PARAM => 'false',
            ][$key] ?? null
        );
        $filter = new Filter($componentFactory, $request, $this->createMock(FilterBuilder::class));

        $filter->getCollection($this->createCollection());

        $this->assertCount(1, $this->idSelects);
        $this->assertStringContainsString(self::WAITING_CONDITION, $this->where($this->idSelects[0]));
    }

    public function testGetDataFiltersOnceAndKeepsTheOrderJoin(): void
    {
        $provider = $this->createProvider();

        $data = $provider->getData();

        $select = $provider->getCollection()->getSelect();
        $this->assertSame(1, substr_count($this->where($select), self::WAITING_CONDITION));
        $this->assertArrayHasKey('order_table', $select->getPart(Select::FROM));
        $this->assertSame(['totalRecords' => 0, 'items' => []], $data);
    }

    private function createProvider(): WaitingDataProvider
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($this->createCollection());

        return new WaitingDataProvider('urgentcargus_awb_listing_data_source', 'id', 'id', $factory);
    }

    private function createCollection(): Collection
    {
        // Only the calls that need a database connection are mocked; the SQL conditions are built for real.
        $connection = $this->createPartialMock(Mysql::class, ['select', 'quote', 'fetchCol', 'fetchOne']);
        $renderer = $this->createMock(SelectRenderer::class);
        $connection->method('select')->willReturnCallback(
            static fn (): Select => new Select($connection, $renderer)
        );
        $connection->method('fetchCol')->willReturnCallback(function (Select $select): array {
            $this->idSelects[] = $select;
            return [];
        });
        $connection->method('fetchOne')->willReturn('0');
        $connection->method('quote')->willReturn("''");

        $resource = $this->createMock(AwbResource::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getMainTable')->willReturn('urgent_cargus_awb');
        $resource->method('getTable')->willReturnArgument(0);
        $resource->method('getIdFieldName')->willReturn('id');

        $fetchStrategy = $this->createMock(FetchStrategyInterface::class);
        $fetchStrategy->method('fetchAll')->willReturn([]);

        return new Collection(
            $this->createMock(EntityFactoryInterface::class),
            $this->createMock(LoggerInterface::class),
            $fetchStrategy,
            $this->createMock(ManagerInterface::class),
            $connection,
            $resource
        );
    }

    private function where(Select $select): string
    {
        return implode(' ', $select->getPart(Select::WHERE));
    }
}
