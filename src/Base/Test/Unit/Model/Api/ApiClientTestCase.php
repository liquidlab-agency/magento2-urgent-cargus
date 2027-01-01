<?php

/**
 * Copyright © - LiquidLab Agency - All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Model\Api;

use DateTime;
use Laminas\Http\Response;
use Magento\Analytics\Model\Connector\Http\Client\Curl;
use Magento\Framework\App\ProductMetadata;
use Magento\Framework\DataObject;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Filesystem\DirectoryList;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;
use Urgent\Base\Api\Data\TokenInterface;
use Urgent\Base\Api\Data\TokenInterfaceFactory;
use Urgent\Base\Api\TokenRepositoryInterface;
use Urgent\Base\Logger\Logger;
use Urgent\Base\Model\Config\Config;
use Urgent\Base\Model\ResourceModel\Token\Collection as TokenCollection;

/**
 * Collaborators of the Cargus API clients over a stubbed HTTP client that records the calls
 */
abstract class ApiClientTestCase extends TestCase
{
    /** @var array<array{string, string}> method and URL of each call after the login */
    protected array $calls = [];

    /** @var string body of every answer after the login */
    protected string $answer = 'true';

    /**
     * The constructor arguments every client shares, in order, without the last two
     */
    protected function createClientArguments(): array
    {
        $config = $this->createMock(Config::class);
        $config->method('getApiIsActive')->willReturn(true);
        $config->method('getApiUrl')->willReturn('https://cargus.test/api/');
        $config->method('getApiKey')->willReturn('key');
        $config->method('getApiUsername')->willReturn('user');
        $config->method('getApiPassword')->willReturn('encrypted');

        $tokenCollection = $this->createMock(TokenCollection::class);
        $tokenCollection->method('setOrder')->willReturnSelf();
        $tokenCollection->method('setPageSize')->willReturnSelf();
        $tokenCollection->method('getSize')->willReturn(0);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getToken')->willReturn('token');
        $tokenFactory = $this->createMock(TokenInterfaceFactory::class);
        $tokenFactory->method('create')->willReturn($token);

        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('date')->willReturnCallback(static fn () => new DateTime());

        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturn('password');

        return [
            $this->createMock(Logger::class),
            $config,
            $tokenCollection,
            $timezone,
            $tokenFactory,
            $this->createMock(TokenRepositoryInterface::class),
            new Json(),
            $this->createMock(DirectoryList::class),
            $encryptor,
        ];
    }

    protected function createProductMetadata(): ProductMetadata
    {
        $metadata = $this->createMock(ProductMetadata::class);
        $metadata->method('getVersion')->willReturn('2.4.7');

        return $metadata;
    }

    protected function createCurl(): Curl
    {
        $curl = $this->createMock(Curl::class);
        $curl->method('request')->willReturnCallback(function (string $method, string $url): Response {
            $response = new Response();
            $response->setStatusCode(200);
            if (str_ends_with($url, 'LoginUser')) {
                $response->setContent('"token"');
                return $response;
            }
            $this->calls[] = [$method, $url];
            $response->setContent($this->answer);

            return $response;
        });

        return $curl;
    }

    protected function createDataObjectFactory(): DataObjectFactory
    {
        $factory = $this->createMock(DataObjectFactory::class);
        $factory->method('create')->willReturnCallback(static fn () => new DataObject());

        return $factory;
    }
}
