<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Model\Api;

use Magento\Framework\HTTP\Adapter\Curl;
use Urgent\Base\Model\Config\Config;

/**
 * Curl with the configured API time limit, for calls a customer is waiting on
 */
class TimedCurlAdapter extends Curl
{
    /**
     * Constructor
     *
     * @param Config $config
     */
    public function __construct(Config $config)
    {
        $this->setOptions(['timeout' => $config->getApiTimeout()]);
    }
}
