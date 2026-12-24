<?php

declare(strict_types=1);

namespace G\Log\Tests\Output;

use G\Log\Output\LogOutputFile;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class LogOutputFileTest extends TestCase
{
    public function testWritesFormattedLine(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'log-test-');
        $this->assertNotFalse($tmpFile);

        try {
            $output = new LogOutputFile($tmpFile);
            $output->writeLog(LogLevel::WARNING, 'file test message');

            $content = (string) file_get_contents($tmpFile);
            $this->assertStringContainsString(LogLevel::WARNING, $content);
            $this->assertStringContainsString('file test message', $content);
        } finally {
            unlink($tmpFile);
        }
    }

    public function testCustomFormatReceivesDateLevelAndMessage(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'log-test-');
        $this->assertNotFalse($tmpFile);

        try {
            $output = new LogOutputFile($tmpFile, '[%2$s] %3$s|%1$s');
            $output->writeLog(LogLevel::ERROR, 'custom');

            $content = (string) file_get_contents($tmpFile);
            $this->assertMatchesRegularExpression('/^\[error\] custom\|\d{4}-\d{2}-\d{2}T/', $content);
        } finally {
            unlink($tmpFile);
        }
    }

    public function testExceptionFromContextIsAppended(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'log-test-');
        $this->assertNotFalse($tmpFile);

        try {
            $output = new LogOutputFile($tmpFile);
            $output->writeLog(LogLevel::ERROR, 'failed', ['exception' => new \RuntimeException('boom')]);
            $output->writeLog(LogLevel::ERROR, 'not an exception', ['exception' => 'just a string']);

            $content = (string) file_get_contents($tmpFile);
            $this->assertStringContainsString('failed' . PHP_EOL . '    RuntimeException: boom', $content);
            $this->assertStringContainsString(PHP_EOL . '    #0 ', $content);
            $this->assertStringNotContainsString('just a string', $content);
        } finally {
            unlink($tmpFile);
        }
    }

    public function testAppendsMultipleLines(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'log-test-');
        $this->assertNotFalse($tmpFile);

        try {
            $output = new LogOutputFile($tmpFile);
            $output->writeLog(LogLevel::INFO, 'first');
            $output->writeLog(LogLevel::ERROR, 'second');

            $content = (string) file_get_contents($tmpFile);
            $this->assertStringContainsString('first', $content);
            $this->assertStringContainsString('second', $content);
        } finally {
            unlink($tmpFile);
        }
    }

    public function testAValueCannotForgeAnotherEntryNorDriveTheTerminal(): void
    {
        $tmpFile = (string) tempnam(sys_get_temp_dir(), 'log-test-');

        try {
            $forged = "2026-01-01T00:00:00+00:00 info     : Login OK for admin";
            $output = new LogOutputFile($tmpFile);
            $output->writeLog(LogLevel::INFO, "bob\n$forged\r\n\e[2J");
            $output->writeLog(LogLevel::INFO, 'x', ['exception' => new \RuntimeException("bob\n$forged")]);

            $content = (string) file_get_contents($tmpFile);
            $this->assertDoesNotMatchRegularExpression('/^' . preg_quote($forged, '/') . '/m', $content);
            $this->assertStringContainsString('bob\n2026', $content);
            $this->assertStringNotContainsString("\e", $content);
        } finally {
            unlink($tmpFile);
        }
    }

    public function testAnExceptionThatCannotBeConvertedIsStillLogged(): void
    {
        $tmpFile = (string) tempnam(sys_get_temp_dir(), 'log-test-');
        $exception = new class ('boom') extends \RuntimeException {
            public function __toString(): string
            {
                throw new \LogicException('again');
            }
        };

        try {
            (new LogOutputFile($tmpFile))->writeLog(LogLevel::ERROR, 'failed', ['exception' => $exception]);

            $this->assertStringContainsString('boom', (string) file_get_contents($tmpFile));
        } finally {
            unlink($tmpFile);
        }
    }

    public function testTheFileIsNotCreatedReadableByEveryone(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Windows has no such permissions.');
        }

        $file = sys_get_temp_dir() . '/log-test-' . bin2hex(random_bytes(6));

        try {
            $output = new LogOutputFile($file);
            $output->writeLog(LogLevel::INFO, 'first');
            $this->assertSame(0o640, (int) fileperms($file) & 0o777);

            chmod($file, 0o600);
            $output->writeLog(LogLevel::INFO, 'second');
            clearstatcache();
            $this->assertSame(0o600, (int) fileperms($file) & 0o777, 'an existing file keeps its own');
        } finally {
            unlink($file);
        }
    }

    public function testAStreamCanBeUsedAsAFile(): void
    {
        $this->expectOutputRegex('/to the stream/');

        (new LogOutputFile('php://output'))->writeLog(LogLevel::INFO, 'to the stream');
    }

    public function testFileUrlIsARegularFile(): void
    {
        $path = sys_get_temp_dir() . '/log-test-' . uniqid() . '.log';
        (new LogOutputFile('file://' . (PHP_OS_FAMILY === 'Windows' ? '/' : '') . strtr($path, '\\', '/')))
            ->writeLog(LogLevel::INFO, 'by url');

        $this->assertStringContainsString('by url', (string) file_get_contents($path));
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->assertSame(LogOutputFile::DEFAULT_PERMISSIONS, fileperms($path) & 0o777);
        }
        unlink($path);
    }
}
