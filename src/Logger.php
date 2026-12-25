<?php

declare(strict_types=1);

namespace G\Log;

use DateTimeInterface;
use G\Log\Output\{LogOutputErrorLog, LogOutputInterface};
use Psr\Log\{AbstractLogger, InvalidArgumentException, LogLevel};
use Stringable;
use Throwable;
use UnitEnum;

/**
 * PSR-3 logger with a minimum severity threshold and pluggable outputs.
 */
class Logger extends AbstractLogger
{
    /**
     * Every PSR-3 level, from the least to the most severe.
     */
    protected const LEVELS = [
        LogLevel::DEBUG,
        LogLevel::INFO,
        LogLevel::NOTICE,
        LogLevel::WARNING,
        LogLevel::ERROR,
        LogLevel::CRITICAL,
        LogLevel::ALERT,
        LogLevel::EMERGENCY,
    ];

    protected const REGEX_PLACEHOLDER = '/\{([\w.\-]+)\}/';

    /** Nesting level after which an array of the context is not detailed. */
    protected const MAX_DEPTH = 6;

    /**
     * @var LogOutputInterface[]
     */
    protected array $logOutputs;

    /**
     * @var mixed[]
     */
    protected array $levelsEnabled = [];

    /**
     * @param mixed $level Minimum level to log, one of the LogLevel constants.
     * @param LogOutputInterface[] $logOutputs Outputs to write to, the PHP system logger by default.
     *
     * @throws InvalidArgumentException If the level is not a PSR-3 level.
     */
    public function __construct($level = LogLevel::INFO, array $logOutputs = [])
    {
        $threshold = array_search($level, self::LEVELS, true);
        if ($threshold === false) {
            throw new InvalidArgumentException(sprintf('The level "%s" is unknown', print_r($level, true)));
        }
        $this->levelsEnabled = array_slice(self::LEVELS, $threshold);

        $this->logOutputs = $logOutputs !== [] ? $logOutputs : [new LogOutputErrorLog()];
    }

    /**
     * @param mixed $level
     * @param string|\Stringable $message
     * @param mixed[] $context
     *
     * @throws InvalidArgumentException If the level is not a PSR-3 level.
     */
    #[\Override]
    public function log(
        $level,
        string|Stringable $message,
        array $context = []
    ): void {
        if (!in_array($level, self::LEVELS, true)) {
            throw new InvalidArgumentException(sprintf('The level "%s" is unknown', print_r($level, true)));
        }

        if (!in_array($level, $this->levelsEnabled, true)) {
            return;
        }

        $messageInterpolated = self::interpolate((string) $message, $context);

        foreach ($this->logOutputs as $logOutput) {
            try {
                $logOutput->writeLog($level, $messageInterpolated, $context);
            } catch (Throwable $exception) {
                // The other outputs still have to receive the entry, and the
                // application to go on: only report the failure.
                $report = sprintf('%s failed: %s', get_debug_type($logOutput), $exception->getMessage());
                error_log(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $report) ?? '');
            }
        }
    }

    /* --- */

    /**
     * Interpolates context values into the message placeholders. Only the values
     * the message refers to are converted.
     *
     * @param string $message
     * @param mixed[] $context
     *
     * @return string
     */
    protected static function interpolate(string $message, array $context = []): string
    {
        return preg_replace_callback(
            self::REGEX_PLACEHOLDER,
            static fn (array $match): string => array_key_exists($match[1], $context)
                ? self::stringify($context[$match[1]])
                : $match[0],
            $message
        ) ?? $message;
    }

    /**
     * PSR-3 §1.3: a context value must never throw nor raise an error.
     */
    private static function stringify(mixed $val): string
    {
        return match (true) {
            is_object($val) => self::stringifyObject($val),
            is_array($val) => json_encode(self::normalize($val)) ?: sprintf('[array(%d)]', count($val)),
            is_bool($val) => $val ? '[true]' : '[false]',
            is_null($val) => '[null]',
            // Casting NAN to string raises a warning since PHP 8.5.
            is_float($val) && is_nan($val) => 'NAN',
            is_scalar($val) => (string) $val,
            default => sprintf('[%s]', gettype($val)),
        };
    }

    private static function stringifyObject(object $val): string
    {
        try {
            return match (true) {
                $val instanceof Throwable => sprintf('[exception %s: %s]', get_debug_type($val), $val->getMessage()),
                $val instanceof Stringable => (string) $val,
                $val instanceof DateTimeInterface => $val->format(DateTimeInterface::RFC3339),
                $val instanceof UnitEnum => get_debug_type($val) . '::' . $val->name,
                default => sprintf('[object %s]', get_debug_type($val)),
            };
        } catch (Throwable) {
            return sprintf('[object %s]', get_debug_type($val));
        }
    }

    /**
     * Values that JSON would refuse, or detail, are rendered as a value on its own: the content
     * of an object is never written to the log.
     *
     * @param mixed[] $values
     *
     * @return mixed[]
     */
    private static function normalize(array $values, int $depth = 1): array
    {
        return array_map(static fn (mixed $val): mixed => match (true) {
            is_array($val) && $depth < self::MAX_DEPTH => self::normalize($val, $depth + 1),
            is_array($val) => sprintf('[array(%d)]', count($val)),
            is_object($val), is_resource($val), is_float($val) && !is_finite($val) => self::stringify($val),
            default => $val,
        }, $values);
    }
}
