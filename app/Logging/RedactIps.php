<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * A log tap that replaces IPv4 and IPv6 addresses with `[ip]` in every message and context
 * value, so no client IP reaches the logs even if one slips into a message or exception.
 * AppServiceProvider adds it to every configured log channel.
 */
class RedactIps
{
    private const IPV4 = '/(?<![\w.])(?:(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)\.){3}(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(?![\w.])/';

    // Full eight-group form, or a compressed form with `::`. Requiring that shape keeps
    // times (14:52:17) and PHP's Class::method out of it.
    private const IPV6 = '/(?<![\w:])(?:(?:[0-9a-f]{1,4}:){7}[0-9a-f]{1,4}|(?:[0-9a-f]{1,4}(?::[0-9a-f]{1,4}){0,6})?::(?:[0-9a-f]{1,4}(?::[0-9a-f]{1,4}){0,6})?)(?![\w:])/i';

    public function __invoke(Logger $logger): void
    {
        $logger->pushProcessor(fn (LogRecord $record): LogRecord => $record->with(
            message: self::redact($record->message),
            context: self::redactArray($record->context),
            extra: self::redactArray($record->extra),
        ));
    }

    public static function redact(string $value): string
    {
        return (string) preg_replace([self::IPV4, self::IPV6], '[ip]', $value);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function redactArray(array $values): array
    {
        array_walk_recursive($values, function (mixed &$value): void {
            if (is_string($value)) {
                $value = self::redact($value);
            }
        });

        return $values;
    }
}
