<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    /** Wraps an injected PDO connection. */
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Creates a native-prepared, utf8mb4 PDO connection from configuration. */
    public static function connect(Config $config): self
    {
        $pdo = new PDO(
            'mysql:host=' . $config->get('DB_HOST') . ';dbname=' . $config->get('DB_NAME') . ';charset=utf8mb4',
            $config->get('DB_USER'),
            $config->get('DB_PASS'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]
        );
        return new self($pdo);
    }

    /** Returns the injected PDO connection for transaction control. */
    public function connection(): PDO
    {
        return $this->pdo;
    }
}
