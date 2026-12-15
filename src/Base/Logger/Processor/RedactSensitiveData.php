<?php
/**
 * Copyright: LiquidLab
 */
declare(strict_types=1);

namespace Urgent\Base\Logger\Processor;

use Monolog\LogRecord;

/**
 * Masks secrets and recipient contact data in Urgent Cargus log messages
 *
 * Runs on every record of Urgent\Base\Logger\Logger (wired in etc/di.xml), so it covers the debug
 * log too. It masks the values of JSON keys that hold a token, a password or contact data, the
 * recipient's name, and bearer tokens; the rest of a request or response stays readable. The
 * LoginUser response body is a bare token with no key around it, so Model\Api\Cargus never passes
 * it to the logger at all.
 */
class RedactSensitiveData
{
    public const REDACTED = '[redacted]';

    /**
     * A JSON key that holds a secret or contact data, and its string or number value
     */
    private const SENSITIVE_KEY_PATTERN = '/("(?:token|access_?token|password|contact_?person|phone(?:_?number)?'
        . '|e-?mail|address_?text|street_?name|building_?number|cod_?postal|zip_?code|postal_?code'
        . '|recipient_?(?:name|contact\w*|phone\w*|e-?mail|address\w*))"\s*:\s*)'
        . '(?:"(?:[^"\\\\]++|\\\\.)*+"|-?\d[\d.eE+\-]*+)/i';

    /**
     * The "name" value inside a "recipient" object (the sender and the localities keep theirs)
     */
    private const RECIPIENT_NAME_PATTERN = '/("recipient"\s*:\s*\{[^{}]*?"name"\s*:\s*)"(?:[^"\\\\]++|\\\\.)*+"/i';

    /**
     * A bearer token, as in an Authorization header
     */
    private const BEARER_PATTERN = '/\b(Bearer\s+)[^\s"\',;]+/i';

    /**
     * Redact the message of a log record
     *
     * @param array|LogRecord $record Monolog 2 passes an array, Monolog 3 a LogRecord
     *
     * @return array|LogRecord
     */
    public function __invoke($record)
    {
        if ($record instanceof LogRecord) {
            return $record->with(message: $this->redact($record->message));
        }
        if (is_array($record) && isset($record['message']) && is_string($record['message'])) {
            $record['message'] = $this->redact($record['message']);
        }

        return $record;
    }

    /**
     * Redact one message
     *
     * @param string $message
     *
     * @return string the whole message is replaced when it cannot be filtered
     */
    public function redact(string $message): string
    {
        $redacted = preg_replace(
            [self::RECIPIENT_NAME_PATTERN, self::SENSITIVE_KEY_PATTERN, self::BEARER_PATTERN],
            ['$1"' . self::REDACTED . '"', '$1"' . self::REDACTED . '"', '$1' . self::REDACTED],
            $message
        );

        return $redacted ?? self::REDACTED;
    }
}
