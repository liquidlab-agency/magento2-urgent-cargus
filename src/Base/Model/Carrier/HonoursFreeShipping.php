<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Model\Carrier;

use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Item\AbstractItem;

/**
 * Free shipping granted by cart price rules, for carriers that price their own rates
 */
trait HonoursFreeShipping
{
    /**
     * Whether a cart price rule ships this request for free: the whole address, or every item in it
     *
     * @param RateRequest $request
     * @return bool
     */
    private function isFreeShipping(RateRequest $request): bool
    {
        if ($request->getFreeShipping()) {
            return true;
        }

        $hasShippableItem = false;
        foreach ($request->getAllItems() ?? [] as $item) {
            // Children are counted through their parent; virtual products are not shipped.
            if ($item->getParentItem() || $item->getProduct()->isVirtual()) {
                continue;
            }
            $hasShippableItem = true;
            if (!$this->isItemFreeShipping($item)) {
                return false;
            }
        }

        return $hasShippableItem;
    }

    /**
     * Whether one cart item ships for free; children shipped separately carry their own flag
     *
     * @param AbstractItem $item
     * @return bool
     */
    private function isItemFreeShipping(AbstractItem $item): bool
    {
        if (!$item->getHasChildren() || !$item->isShipSeparately()) {
            return (bool)$item->getFreeShipping();
        }

        foreach ($item->getChildren() as $child) {
            if (!$child->getProduct()->isVirtual() && !$child->getFreeShipping()) {
                return false;
            }
        }

        return true;
    }
}
