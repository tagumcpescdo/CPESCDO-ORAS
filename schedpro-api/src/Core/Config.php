<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Config
{
    /**
     * Creates configuration from parsed key/value settings.
     * @param array<string, string> $values
     */
    public function __construct(private readonly array $values)
    {
    }

    /** Loads application settings from a protected environment file. */
    public static function fromEnvironment(?string $file = null): self
    {
        if ($file === null) {
            $configuredPath = getenv('SCHEDPRO_ENV_FILE');
            $outsideRootCandidates = [
                dirname(__DIR__, 5) . DIRECTORY_SEPARATOR . 'schedpro.env',
                dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'schedpro.env',
            ];
            $file = $configuredPath !== false
                ? $configuredPath
                : (is_file($outsideRootCandidates[0])
                    ? $outsideRootCandidates[0]
                    : $outsideRootCandidates[1]);
        }
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Application environment file is unavailable.');
        }

        $values = parse_ini_file($file, false, INI_SCANNER_RAW);
        if (!is_array($values)) {
            throw new RuntimeException('Application environment file is invalid.');
        }

        return new self(array_map('strval', $values));
    }

    /** Returns a required nonempty configuration value. */
    public function get(string $key): string
    {
        if (!isset($this->values[$key]) || $this->values[$key] === '') {
            throw new RuntimeException('Required application configuration is missing.');
        }
        return $this->values[$key];
    }

    /** Returns a setting or its non-secret default. */
    public function getOr(string $key, string $fallback): string
    {
        return $this->values[$key] ?? $fallback;
    }

    /** Reports whether production error handling should be used. */
    public function isProduction(): bool
    {
        return $this->getOr('APP_ENV', 'production') === 'production';
    }
}
