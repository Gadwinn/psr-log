<?php

declare(strict_types=1);

namespace G\Log\Output;

use Throwable;

/**
 * Text of an entry, for the outputs that write one entry per line.
 *
 * @internal
 */
trait LineTrait
{
    /**
     * The message on a single line, then the exception of the context, indented:
     * no value can pass for another entry, nor drive the terminal showing the log.
     *
     * @param mixed[] $context
     */
    private function text(string $message, array $context): string
    {
        $text = $this->visible($message);

        // PSR-3 §1.3: the "exception" key must be checked before being used as an exception.
        $exception = $context['exception'] ?? null;
        if (!$exception instanceof Throwable) {
            return $text;
        }

        try {
            $details = (string) $exception;
        } catch (Throwable) {
            $details = sprintf('%s: %s', get_class($exception), $exception->getMessage());
        }

        foreach (preg_split('/\r\n|\r|\n/', $details) ?: [] as $line) {
            $text .= PHP_EOL . '    ' . $this->visible($line);
        }

        return $text;
    }

    /**
     * Replaces the control characters, tabs excepted, by their escape sequence.
     */
    private function visible(string $text): string
    {
        return (string) preg_replace_callback(
            '/[\x00-\x08\x0A-\x1F\x7F]|\xC2[\x80-\x9F]/',
            static fn (array $match): string => match ($match[0]) {
                "\n" => '\n',
                "\r" => '\r',
                default => '\x' . strtoupper(bin2hex($match[0])),
            },
            $text
        );
    }
}
