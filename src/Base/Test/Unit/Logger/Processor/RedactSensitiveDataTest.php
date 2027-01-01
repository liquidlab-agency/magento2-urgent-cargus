<?php
/**
 * Copyright: LiquidLab
 */
declare(strict_types=1);

namespace Urgent\Base\Test\Unit\Logger\Processor;

use Magento\Framework\Serialize\Serializer\Json;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use Urgent\Base\Logger\Logger;
use Urgent\Base\Logger\Processor\RedactSensitiveData;

/**
 * Secrets and recipient contact data never reach the Urgent Cargus log
 */
class RedactSensitiveDataTest extends TestCase
{
    private const REDACTED = RedactSensitiveData::REDACTED;

    /** @var RedactSensitiveData */
    private RedactSensitiveData $processor;

    protected function setUp(): void
    {
        $this->processor = new RedactSensitiveData();
    }

    /**
     * The request CreateAwb::getAwbData() logs before an AWB is created
     */
    public function testDomesticAwbRequestKeepsNoRecipientContactData(): void
    {
        $payload = [
            'Sender' => ['LocationId' => '201'],
            'Recipient' => [
                'LocationId' => null,
                'Name' => 'Ana Popescu',
                'CountyId' => null,
                'CountyName' => 'Constanța',
                'LocalityId' => null,
                'LocalityName' => 'Constanța',
                'StreetId' => null,
                'StreetName' => '-',
                'AddressText' => 'Str. Mihai Viteazu 12, ap. 3',
                'ContactPerson' => 'Ana Popescu',
                'PhoneNumber' => '0722123456',
                'Email' => 'ana@example.com',
                'CodPostal' => '900001',
            ],
            'Parcels' => 1,
            'TotalWeight' => 2,
            'PackageContent' => 'Carte',
            'CustomString' => '000001234',
        ];

        $logged = $this->redactJson($payload);

        foreach (['Name', 'StreetName', 'AddressText', 'ContactPerson', 'PhoneNumber', 'Email', 'CodPostal'] as $key) {
            self::assertSame(self::REDACTED, $logged['Recipient'][$key], $key);
        }
        self::assertSame('Constanța', $logged['Recipient']['CountyName']);
        self::assertSame('Constanța', $logged['Recipient']['LocalityName']);
        self::assertSame($payload['Sender'], $logged['Sender']);
        self::assertSame('000001234', $logged['CustomString']);
        self::assertSame('Carte', $logged['PackageContent']);
    }

    /**
     * The request CreateAwb::getExternalAwbData() logs for a shipment abroad
     */
    public function testExternalAwbRequestKeepsNoRecipientContactData(): void
    {
        $payload = [
            'sender' => ['pickupLocationId' => '201', 'name' => 'string', 'countyId' => 0],
            'recipient' => [
                'pickupLocationId' => 0,
                'name' => 'Ana Popescu',
                'contactPerson' => 'Ana Popescu',
                'countyName' => 'Sofia',
                'localityName' => 'Sofia',
                'streetName' => 'ul. Vitosha 1',
                'buildingNumber' => ' ',
                'addressText' => 'ul. Vitosha 1',
                'phoneNumber' => '+359888123456',
                'email' => 'ana@example.com',
                'zipCode' => '1000',
                'countryId' => 2,
            ],
            'serviceId' => 41,
        ];

        $logged = $this->redactJson($payload);

        $redactedKeys = [
            'name', 'contactPerson', 'streetName', 'buildingNumber', 'addressText', 'phoneNumber', 'email', 'zipCode',
        ];
        foreach ($redactedKeys as $key) {
            self::assertSame(self::REDACTED, $logged['recipient'][$key], $key);
        }
        self::assertSame('Sofia', $logged['recipient']['countyName']);
        self::assertSame('Sofia', $logged['recipient']['localityName']);
        self::assertSame(2, $logged['recipient']['countryId']);
        self::assertSame('string', $logged['sender']['name']);
        self::assertSame(41, $logged['serviceId']);
    }

    public function testErrorMessageWithAResponseBodyIsRedacted(): void
    {
        $message = 'Request Status: 400 Body: [{"Recipient":{"Name":"Ana \"Ani\" Pop","PhoneNumber":40722123456}}]';

        self::assertSame(
            'Request Status: 400 Body: [{"Recipient":{"Name":"' . self::REDACTED . '","PhoneNumber":"'
            . self::REDACTED . '"}}]',
            $this->processor->redact($message)
        );
    }

    public function testTokensAndPasswordsAreRedacted(): void
    {
        self::assertSame(
            '{"UserName":"shop-user","Password":"' . self::REDACTED . '"}',
            $this->processor->redact('{"UserName":"shop-user","Password":"S3cret-Pass!"}')
        );
        self::assertSame(
            '{"token":"' . self::REDACTED . '","access_token":"' . self::REDACTED . '","expires":3600}',
            $this->processor->redact('{"token":"abc.def","access_token":"ghi","expires":3600}')
        );
        self::assertSame(
            'Authorization: Bearer ' . self::REDACTED,
            $this->processor->redact('Authorization: Bearer abc.DEF-123_x')
        );
    }

    public function testOtherMessagesAreLeftAsTheyAre(): void
    {
        foreach ([
            'GET https://cargus.test/api/Localities?countryId=1&countyId=13',
            '[{"CountyId":13,"Name":"Constanta","Abbreviation":"CT"}]',
            'Cron(urgent_cargus_nomenclature) Started',
            '',
        ] as $message) {
            self::assertSame($message, $this->processor->redact($message));
        }
    }

    public function testModuleLoggerWritesRedactedMessages(): void
    {
        $handler = new TestHandler();
        $logger = new Logger('UrgentCargusLogger', [$handler], [$this->processor]);

        $logger->info('{"Recipient":{"Name":"Ana Popescu","Email":"ana@example.com"}}');
        $logger->critical('Authorization: Bearer abc.def');

        $messages = array_map(static fn ($record): string => (string)$record['message'], $handler->getRecords());
        self::assertSame(
            [
                '{"Recipient":{"Name":"' . self::REDACTED . '","Email":"' . self::REDACTED . '"}}',
                'Authorization: Bearer ' . self::REDACTED,
            ],
            $messages
        );
    }

    public function testArrayRecordsAreRedactedToo(): void
    {
        $record = ['message' => '{"Password":"S3cret-Pass!"}', 'context' => [], 'level' => 200];

        self::assertSame(
            ['message' => '{"Password":"' . self::REDACTED . '"}', 'context' => [], 'level' => 200],
            ($this->processor)($record)
        );
    }

    public function testLogRecordsAreRedacted(): void
    {
        if (!class_exists(LogRecord::class)) {
            self::markTestSkipped('Monolog 2 passes arrays, covered by testArrayRecordsAreRedactedToo.');
        }
        $record = new LogRecord(new \DateTimeImmutable(), 'UrgentCargusLogger', Level::Info, 'Bearer abc');

        self::assertSame('Bearer ' . self::REDACTED, ($this->processor)($record)->message);
    }

    public function testDiWiresTheProcessorIntoTheModuleLogger(): void
    {
        $di = simplexml_load_file(dirname(__DIR__, 4) . '/etc/di.xml');
        self::assertNotFalse($di);
        $items = $di->xpath(
            '//type[@name="Urgent\Base\Logger\Logger"]/arguments/argument[@name="processors"]/item'
        );

        self::assertSame(
            [RedactSensitiveData::class],
            array_map(static fn ($item): string => trim((string)$item), $items)
        );
    }

    /**
     * Serialize like the module does, redact, and read the result back
     */
    private function redactJson(array $payload): array
    {
        $logged = json_decode($this->processor->redact((new Json())->serialize($payload)), true);
        self::assertIsArray($logged);

        return $logged;
    }
}
