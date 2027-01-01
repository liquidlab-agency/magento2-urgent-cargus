<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Exception;

use Magento\Framework\Exception\LocalizedException;

/**
 * The order must not be sent to the courier; the message tells the admin why
 */
class OrderNotShippableException extends LocalizedException
{
}
