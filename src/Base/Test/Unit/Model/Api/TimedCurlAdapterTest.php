<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Model\Api;

use PHPUnit\Framework\TestCase;
use Urgent\Base\Model\Api\TimedCurlAdapter;
use Urgent\Base\Model\Config\Config;

class TimedCurlAdapterTest extends TestCase
{
    public function testTheLivePriceClientStopsAtTheConfiguredTimeout(): void
    {
        $adapter = $this->getLivePriceAdapter();
        $this->assertSame(TimedCurlAdapter::class, $adapter, 'The live price client has no time limit');

        // A local server that accepts the connection and never answers.
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $config = $this->createMock(Config::class);
        $config->method('getApiTimeout')->willReturn(1);

        $curl = new TimedCurlAdapter($config);
        $started = microtime(true);
        $curl->write('GET', 'http://' . stream_socket_get_name($server, false) . '/');
        $curl->read();
        $seconds = microtime(true) - $started;
        $error = $curl->getErrno();
        $curl->close();
        fclose($server);

        $this->assertSame(CURLE_OPERATION_TIMEDOUT, $error);
        $this->assertLessThan(5, $seconds);
    }

    /**
     * The curl class the dependency injection settings give the live price request
     */
    private function getLivePriceAdapter(): ?string
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../../etc/di.xml');

        $client = $this->getArgument($xml, 'type', 'Urgent\Base\Model\Api\ShippingCalculation', 'curl');
        $factory = $this->getArgument($xml, 'virtualType', (string)$client, 'curlFactory');

        return $this->getArgument($xml, 'virtualType', (string)$factory, 'instanceName');
    }

    private function getArgument(\SimpleXMLElement $xml, string $node, string $name, string $argument): ?string
    {
        $found = $xml->xpath(sprintf('%s[@name="%s"]/arguments/argument[@name="%s"]', $node, $name, $argument));

        return $found ? trim((string)$found[0]) : null;
    }
}
