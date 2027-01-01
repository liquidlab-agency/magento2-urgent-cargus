<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Ui\Component;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The data behind each admin grid and page needs the same permission as the page itself
 */
class DataSourceAclTest extends TestCase
{
    #[DataProvider('dataSources')]
    public function testDataSourceNeedsThePagePermission(string $component, string $resource): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../../../' . $component . '.xml');

        $this->assertSame($resource, (string)$xml->dataSource->aclResource);
    }

    public static function dataSources(): array
    {
        $base = 'Base/view/adminhtml/ui_component/urgentcargus_';
        $old = 'CargusOldAwb/view/adminhtml/ui_component/cargus_old_awb_';

        return [
            [$base . 'awb_listing', 'Urgent_Base::awb_grid'],
            [$base . 'awb_view', 'Urgent_Base::awb_view'],
            [$base . 'awb_edit', 'Urgent_Base::awb_edit'],
            [$base . 'valid_listing', 'Urgent_Base::awb_valid_grid'],
            [$base . 'valid_view', 'Urgent_Base::awb_view'],
            [$base . 'pickup_listing', 'Urgent_Base::pickup_grid'],
            [$base . 'pickup_add', 'Urgent_Base::pickup_edit'],
            [$old . 'listing', 'Urgent_CargusOldAwb::old_index'],
            [$old . 'view', 'Urgent_CargusOldAwb::old_view'],
        ];
    }
}
