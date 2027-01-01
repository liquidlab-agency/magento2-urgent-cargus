<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Model;

use Magento\Framework\Phrase;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;

/**
 * Whether an order may be sent to the courier
 */
class OrderShippingCheck
{
    /** @var OrderFactory $_orderFactory */
    private OrderFactory $_orderFactory;

    /**
     * Constructor
     *
     * @param OrderFactory $orderFactory
     */
    public function __construct(OrderFactory $orderFactory)
    {
        $this->_orderFactory = $orderFactory;
    }

    /**
     * Why the order must not be sent to the courier, or null when it may be
     *
     * @param OrderInterface $order
     * @return Phrase|null
     */
    public function getRefusalReason(OrderInterface $order): ?Phrase
    {
        $number = $order->getIncrementId();
        switch ($order->getState()) {
            case Order::STATE_HOLDED:
                return __('Order %1 is on hold, so it cannot be sent to Cargus.', $number);
            case Order::STATE_CANCELED:
                return __('Order %1 is canceled, so it cannot be sent to Cargus.', $number);
            case Order::STATE_CLOSED:
                return __('Order %1 is closed, so it cannot be sent to Cargus.', $number);
            case Order::STATE_PAYMENT_REVIEW:
                return __('Order %1 is in payment review, so it cannot be sent to Cargus.', $number);
        }

        // Other modules can block shipping without changing the state. An order that already has a shipment
        // stays bookable although there is nothing left to ship.
        if ($order instanceof Order && !$order->canShip() && !$order->hasShipments()) {
            return __('Order %1 cannot be shipped, so it cannot be sent to Cargus.', $number);
        }

        return null;
    }

    /**
     * The same check for the order an AWB row was made from
     *
     * @param string $incrementId
     * @return Phrase|null
     */
    public function getRefusalReasonByIncrementId(string $incrementId): ?Phrase
    {
        $order = $this->_orderFactory->create()->loadByIncrementId($incrementId);

        return $order->getEntityId() ? $this->getRefusalReason($order) : null;
    }
}
