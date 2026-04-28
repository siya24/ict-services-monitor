<?php

namespace ICTMonitor\Core;

class Logger
{
    private string $logDir;

    public function __construct(string $logDir)
    {
        $this->logDir = rtrim($logDir, '/\\');
        if (!is_dir($this->logDir)) {
            mkdir($this->logDir, 0755, true);
        }
    }

    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('WARNING', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('ERROR', $message, $context);
    }

    private function write(string $level, string $message, array $context = []): void
    {
        $date     = date('Y-m-d');
        $time     = date('Y-m-d H:i:s');
        $file     = $this->logDir . "/monitor-{$date}.log";
        $ctx      = empty($context) ? '' : ' ' . json_encode($context, JSON_UNESCAPED_SLASHES);
        $line     = "[{$time}] [{$level}] {$message}{$ctx}" . PHP_EOL;
        file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}
