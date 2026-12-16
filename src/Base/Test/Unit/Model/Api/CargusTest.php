<?php
/**
 * Copyright: LiquidLab
 */
declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Model\Api;

use Laminas\Http\Response as HttpResponse;
use Magento\Analytics\Model\Connector\Http\Client\Curl;
use Magento\Framework\App\ProductMetadata;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ScopeResolverInterface;
use Magento\Framework\DataObject;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Filesystem\DirectoryList;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime as StdlibDateTime;
use Magento\Framework\Stdlib\DateTime\Intl\DateFormatterFactory;
use Magento\Framework\Stdlib\DateTime\Timezone;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Urgent\Base\Api\Data\TokenInterface;
use Urgent\Base\Api\Data\TokenInterfaceFactory;
use Urgent\Base\Api\TokenRepositoryInterface;
use Urgent\Base\Logger\Logger;
use Urgent\Base\Logger\Processor\RedactSensitiveData;
use Urgent\Base\Model\Api\Nomenclature\City;
use Urgent\Base\Model\Config\Config;
use Urgent\Base\Model\ResourceModel\Token\Collection as TokenCollection;

/**
 * Token reuse, expiry and the one-time re-login of the Cargus API client
 *
 * Runs the real Nomenclature\City call (the nomenclature cron's call) against a stubbed HTTP client,
 * with Magento's real Timezone under the ro_RO locale, the store default that cron runs with.
 */
class CargusTest extends TestCase
{
    /** Newest row of urgent_cargus_token on the temanovelart live server, unchanged since 27 Jul 2026 */
    private const JULY_EXPIRY = '2026-07-27 01:30:33';

    private const PASSWORD = 'S3cret-Pass!';

    /** @var Config&MockObject */
    private MockObject $config;

    /** @var TokenCollection&MockObject */
    private MockObject $tokenCollection;

    /** @var Curl&MockObject */
    private MockObject $curl;

    /** @var TestHandler records what the module logger writes */
    private TestHandler $logHandler;

    /** @var bool the urgent_cargus/debug/logger setting */
    private bool $debug = false;

    /** @var array<string, list<HttpResponse>> responses queued per endpoint */
    private array $responses = [];

    /** @var list<array{method: string, url: string, headers: array}> */
    private array $requests = [];

    /** @var list<TokenInterface> */
    private array $savedTokens = [];

    /** @var string PHP default timezone before the test */
    private string $defaultTimezone;

    /** @var string intl default locale before the test */
    private string $defaultLocale;

    protected function setUp(): void
    {
        $this->defaultTimezone = date_default_timezone_get();
        $this->defaultLocale = \Locale::getDefault();
        \Locale::setDefault('ro_RO');

        $this->config = $this->createMock(Config::class);
        $this->config->method('getApiIsActive')->willReturn(true);
        $this->config->method('getApiUrl')->willReturn('https://cargus.test/api/');
        $this->config->method('getApiKey')->willReturn('subscription-key');
        $this->config->method('getApiUsername')->willReturn('shop-user');
        $this->config->method('getApiPassword')->willReturn('encrypted-password');
        $this->config->method('getApiTimeout')->willReturn(10);
        $this->config->method('getDebugLogger')->willReturnCallback(fn (): bool => $this->debug);

        $this->tokenCollection = $this->createMock(TokenCollection::class);
        $this->tokenCollection->method('setOrder')->willReturnSelf();
        $this->tokenCollection->method('setPageSize')->willReturnSelf();

        $this->curl = $this->createMock(Curl::class);
        $this->curl->method('request')->willReturnCallback(
            function (string $method, string $url, array $body = [], array $headers = []): HttpResponse {
                $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers];
                $endpoint = $this->endpoint($url);
                if (empty($this->responses[$endpoint])) {
                    return $this->response(500, '"No response queued for ' . $endpoint . '"');
                }

                return array_shift($this->responses[$endpoint]);
            }
        );

        $this->logHandler = new TestHandler();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->defaultTimezone);
        \Locale::setDefault($this->defaultLocale);
    }

    public function testJulyExpiryCountsAsExpiredUnderRoRoLocale(): void
    {
        self::assertTrue($this->city()->isExpired(self::JULY_EXPIRY));
    }

    public function testNomenclatureCallLogsInAgainWhenTheSavedTokenIsFromJuly(): void
    {
        $this->givenSavedToken('july-token', self::JULY_EXPIRY);
        $this->responses['LoginUser'] = [$this->response(200, '"fresh-token"')];
        $this->responses['Localities'] = [$this->response(200, '[{"LocalityId":1}]')];

        $localities = $this->city()->setCountryId(1)->setCountyId(13)->execute();

        self::assertSame([['LocalityId' => 1]], $localities);
        self::assertSame(['LoginUser', 'Localities'], $this->calledEndpoints());
        self::assertContains('Authorization: Bearer fresh-token', $this->requests[1]['headers']);
    }

    public function testTokenStillValidIsReused(): void
    {
        $this->givenSavedToken('saved-token', gmdate('Y-m-d H:i:s', time() + 3600));

        self::assertSame('saved-token', $this->city()->callLogin());
        self::assertSame([], $this->calledEndpoints());
    }

    public function testExpiryIsReadAsUtcWhateverTheDefaultTimezone(): void
    {
        $city = $this->city();
        foreach (['Pacific/Kiritimati', 'America/Adak', 'Europe/Bucharest'] as $timezone) {
            date_default_timezone_set($timezone);
            self::assertTrue($city->isExpired(gmdate('Y-m-d H:i:s', time() - 60)), $timezone);
            self::assertFalse($city->isExpired(gmdate('Y-m-d H:i:s', time() + 60)), $timezone);
        }
    }

    #[DataProvider('unreadableExpiryProvider')]
    public function testUnreadableExpiryCountsAsExpired(string $available): void
    {
        self::assertTrue($this->city()->isExpired($available));
    }

    public static function unreadableExpiryProvider(): array
    {
        return [
            'empty' => [''],
            'not a date' => ['soon'],
            'ro_RO short format' => ['27.07.2026, 01:30'],
            'impossible date' => ['2033-02-30 01:30:33'],
        ];
    }

    public function testFreshLoginSavesTheExpiryTwentyHoursAheadInUtc(): void
    {
        date_default_timezone_set('Europe/Bucharest');
        $this->givenSavedToken('july-token', self::JULY_EXPIRY);
        $this->responses['LoginUser'] = [$this->response(200, '"fresh-token"')];
        $this->tokenCollection->expects(self::once())->method('clear');

        $before = time();
        self::assertSame('fresh-token', $this->city()->callLogin());
        $after = time();

        self::assertCount(1, $this->savedTokens);
        self::assertSame('fresh-token', $this->savedTokens[0]->getToken());
        $expiry = \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $this->savedTokens[0]->getAvailable(),
            new \DateTimeZone('UTC')
        );
        self::assertNotFalse($expiry);
        self::assertGreaterThanOrEqual($before + 72000, $expiry->getTimestamp());
        self::assertLessThanOrEqual($after + 72000, $expiry->getTimestamp());
    }

    #[DataProvider('authFailureStatusProvider')]
    public function testRefusedTokenLogsInAgainOnceAndRetriesOnce(int $status): void
    {
        $this->givenSavedToken('saved-token', gmdate('Y-m-d H:i:s', time() + 3600));
        $this->responses['Localities'] = [
            $this->response($status, '"Failed to authenticate!"'),
            $this->response(200, '[{"LocalityId":1}]'),
        ];
        $this->responses['LoginUser'] = [$this->response(200, '"fresh-token"')];

        $localities = $this->city()->setCountryId(1)->setCountyId(13)->execute();

        self::assertSame([['LocalityId' => 1]], $localities);
        self::assertSame(['Localities', 'LoginUser', 'Localities'], $this->calledEndpoints());
        self::assertContains('Authorization: Bearer saved-token', $this->requests[0]['headers']);
        self::assertContains('Authorization: Bearer fresh-token', $this->requests[2]['headers']);
        self::assertNotContains('Authorization: Bearer saved-token', $this->requests[2]['headers']);
        self::assertCount(1, $this->savedTokens);
    }

    public static function authFailureStatusProvider(): array
    {
        return ['HTTP 401' => [401], 'HTTP 409' => [409]];
    }

    public function testRetryHappensOnlyOnce(): void
    {
        $this->givenSavedToken('saved-token', gmdate('Y-m-d H:i:s', time() + 3600));
        $this->responses['Localities'] = [
            $this->response(409, '"Failed to authenticate!"'),
            $this->response(409, '"Failed to authenticate!"'),
            $this->response(200, '[{"LocalityId":1}]'),
        ];
        $this->responses['LoginUser'] = [
            $this->response(200, '"fresh-token"'),
            $this->response(200, '"second-fresh-token"'),
        ];

        $localities = $this->city()->setCountryId(1)->setCountyId(13)->execute();

        self::assertSame([], $localities);
        self::assertSame(['Localities', 'LoginUser', 'Localities'], $this->calledEndpoints());
    }

    public function testNoRetryWhenTheNewLoginFails(): void
    {
        $this->givenSavedToken('saved-token', gmdate('Y-m-d H:i:s', time() + 3600));
        $this->responses['Localities'] = [
            $this->response(409, '"Failed to authenticate!"'),
            $this->response(200, '[{"LocalityId":1}]'),
        ];
        $this->responses['LoginUser'] = [
            $this->response(409, '"Failed to authenticate!"'),
            $this->response(200, '"fresh-token"'),
        ];

        $localities = $this->city()->setCountryId(1)->setCountyId(13)->execute();

        self::assertSame([], $localities);
        self::assertSame(['Localities', 'LoginUser'], $this->calledEndpoints());
        self::assertSame([], $this->savedTokens);
    }

    public function testOtherErrorsAreNotRetried(): void
    {
        $this->givenSavedToken('saved-token', gmdate('Y-m-d H:i:s', time() + 3600));
        $this->responses['Localities'] = [
            $this->response(500, '"Server error"'),
            $this->response(200, '[{"LocalityId":1}]'),
        ];

        self::assertSame([], $this->city()->setCountryId(1)->setCountyId(13)->execute());
        self::assertSame(['Localities'], $this->calledEndpoints());
    }

    public function testRequestWithoutBearerTokenIsNotRetried(): void
    {
        $this->responses['PudoPoints'] = [
            $this->response(409, '"Failed to authenticate!"'),
            $this->response(200, '[]'),
        ];
        $city = $this->city();
        $client = $city->newClient();
        $client->setUri('https://cargus.test/api/PudoPoints');

        $result = $city->callDoRequest($client);

        self::assertFalse($result['success']);
        self::assertSame(['PudoPoints'], $this->calledEndpoints());
    }

    public function testDebugLogNeverHoldsTheTokenOrThePassword(): void
    {
        $this->debug = true;
        $this->givenSavedToken('july-token', self::JULY_EXPIRY);
        $this->responses['LoginUser'] = [
            $this->response(200, '"first-fresh-token"'),
            $this->response(200, '"second-fresh-token"'),
        ];
        $this->responses['Localities'] = [
            $this->response(409, '"Failed to authenticate!"'),
            $this->response(200, '[{"LocalityId":1}]'),
        ];

        $localities = $this->city()->setCountryId(1)->setCountyId(13)->execute();

        self::assertSame([['LocalityId' => 1]], $localities);
        $log = implode("\n", array_map(
            static fn ($record): string => (string)$record['message'],
            $this->logHandler->getRecords()
        ));
        self::assertStringContainsString('[token redacted]', $log);
        self::assertStringContainsString('retrying once', $log);
        $secrets = ['first-fresh-token', 'second-fresh-token', 'july-token', self::PASSWORD, 'encrypted-password'];
        foreach ($secrets as $secret) {
            self::assertStringNotContainsString($secret, $log);
        }
    }

    /**
     * The real City API class, with test access to the protected token methods
     */
    private function city(): City
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnMap([['encrypted-password', self::PASSWORD]]);

        $tokenFactory = $this->createMock(TokenInterfaceFactory::class);
        $tokenFactory->method('create')->willReturnCallback(fn (): TokenInterface => $this->token('', ''));

        $tokenRepository = $this->createMock(TokenRepositoryInterface::class);
        $tokenRepository->method('save')->willReturnCallback(
            function (TokenInterface $token): TokenInterface {
                $this->savedTokens[] = $token;
                return $token;
            }
        );

        $productMetadata = $this->createMock(ProductMetadata::class);
        $productMetadata->method('getVersion')->willReturn('2.4.8');

        $dataObjectFactory = $this->createMock(DataObjectFactory::class);
        $dataObjectFactory->method('create')->willReturnCallback(static fn (): DataObject => new DataObject());

        return new class(
            new Logger('UrgentCargusLogger', [$this->logHandler], [new RedactSensitiveData()]),
            $this->config,
            $this->tokenCollection,
            $this->roRoTimezone(),
            $tokenFactory,
            $tokenRepository,
            new Json(),
            $this->createMock(DirectoryList::class),
            $encryptor,
            $productMetadata,
            $this->curl,
            $dataObjectFactory
        ) extends City {
            public function isExpired(string $available): bool
            {
                return $this->isTokenExpired($available);
            }

            public function callLogin(bool $forceToken = false): string
            {
                return $this->login($forceToken);
            }

            public function newClient(): DataObject
            {
                return $this->getClient();
            }

            public function callDoRequest(DataObject $client): array
            {
                return $this->doRequest($client);
            }
        };
    }

    /**
     * Magento's Timezone as cron sees it on the live store: locale ro_RO, Europe/Bucharest
     */
    private function roRoTimezone(): Timezone
    {
        $localeResolver = $this->createMock(ResolverInterface::class);
        $localeResolver->method('getLocale')->willReturn('ro_RO');
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('Europe/Bucharest');

        return new Timezone(
            $this->createMock(ScopeResolverInterface::class),
            $localeResolver,
            new StdlibDateTime(),
            $scopeConfig,
            'store',
            'general/locale/timezone',
            new DateFormatterFactory()
        );
    }

    private function givenSavedToken(string $token, string $available): void
    {
        $this->tokenCollection->method('getSize')->willReturn(1);
        $this->tokenCollection->method('getFirstItem')->willReturn($this->token($token, $available));
    }

    private function token(string $token, string $available): TokenInterface
    {
        return new class($token, $available) implements TokenInterface {
            public function __construct(private string $token, private string $available)
            {
            }

            public function getId()
            {
                return null;
            }

            public function getToken(): string
            {
                return $this->token;
            }

            public function getAvailable(): string
            {
                return $this->available;
            }

            public function setId($id)
            {
                return $this;
            }

            public function setToken(string $token): TokenInterface
            {
                $this->token = $token;
                return $this;
            }

            public function setAvailable(string $available): TokenInterface
            {
                $this->available = $available;
                return $this;
            }
        };
    }

    private function response(int $status, string $body): HttpResponse
    {
        $response = new HttpResponse();
        $response->setStatusCode($status);
        $response->setContent($body);

        return $response;
    }

    private function endpoint(string $url): string
    {
        return basename((string)parse_url($url, PHP_URL_PATH));
    }

    /**
     * @return list<string>
     */
    private function calledEndpoints(): array
    {
        return array_map(fn (array $request): string => $this->endpoint($request['url']), $this->requests);
    }
}
