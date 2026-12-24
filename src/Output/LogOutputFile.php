<?php

declare(strict_types=1);

namespace G\Log\Output;

class LogOutputFile implements LogOutputInterface
{
    use LineTrait;

    public const DEFAULT_PERMISSIONS = 0o640;

    /**
     * @param string $filename    Path of the file, or a stream such as "php://stderr".
     * @param string $format      sprintf() format: %1$s = date, %2$s = level, %3$s = message.
     * @param int    $permissions Permissions given to the file when it is created.
     */
    public function __construct(
        protected string $filename,
        protected string $format = '%1$s %2$-9s: %3$s' . PHP_EOL,
        protected int $permissions = self::DEFAULT_PERMISSIONS
    ) { //
    }

    public function writeLog($level, string $message, array $context = []): void
    {
        $line = sprintf(
            $this->format,
            date('c'),
            print_r(
                $level,
                true
            ),
            $this->text($message, $context)
        );

        // Only a regular file can be locked
        if (str_contains($this->filename, '://') && stripos($this->filename, 'file://') !== 0) {
            file_put_contents($this->filename, $line, FILE_APPEND);

            return;
        }

        $this->create();
        file_put_contents($this->filename, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Creates the file, if missing, with its permissions set before anything is written to it.
     */
    private function create(): void
    {
        $handle = file_exists($this->filename) ? false : @fopen($this->filename, 'x');
        if ($handle !== false) {
            @chmod($this->filename, $this->permissions);
            fclose($handle);
        }
    }
}
