<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database;
use App\Repositories\ServiceRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class ServiceRepositoryTest extends TestCase
{
    private Database $database;

    protected function setUp(): void
    {
        $this->database = new Database(new PDO('sqlite::memory:'));
        $pdo = $this->database->connection();
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, title TEXT, description TEXT, is_active INTEGER)');
        $pdo->exec("INSERT INTO services (id, title, description, is_active) VALUES
            (1, 'Career guidance', 'Career support', 1),
            (2, 'Job Posting', 'Job vacancy support', 0)");
    }

    public function testInactiveServicesAreNotListedForBooking(): void
    {
        $repository = new ServiceRepository($this->database);

        self::assertSame([['id' => 1, 'title' => 'Career guidance', 'description' => 'Career support']], $repository->listActiveServices());
        self::assertFalse($repository->isActiveService(2));
    }
}
