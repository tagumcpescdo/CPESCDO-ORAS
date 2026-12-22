<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;
use App\Repositories\AdminRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

$username = trim((string)readline('Superadmin username: '));
if (preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username) !== 1) {
    fwrite(STDERR, "Username must be 3 to 50 characters and use letters, numbers, dots, underscores, or hyphens.\n");
    exit(1);
}

$password = (string)readline('Superadmin password (12 to 72 characters; input is visible): ');
if (strlen($password) < 12 || strlen($password) > 72) {
    fwrite(STDERR, "Password must be between 12 and 72 characters.\n");
    exit(1);
}

$admins = new AdminRepository(Database::connect(Config::fromEnvironment()));
if ($admins->exists()) {
    fwrite(STDERR, "An admin account already exists; use the superadmin account manager instead.\n");
    exit(1);
}

$algorithm = defined('PASSWORD_ARGON2ID') ? constant('PASSWORD_ARGON2ID') : PASSWORD_BCRYPT;
$options = $algorithm === PASSWORD_BCRYPT ? ['cost' => 12] : [];
$passwordHash = password_hash($password, $algorithm, $options);
if (!is_string($passwordHash)) {
    fwrite(STDERR, "The password could not be securely stored.\n");
    exit(1);
}

$id = $admins->create($username, $passwordHash);
fwrite(STDOUT, "Created superadmin account #{$id}. Sign in to CPESCDO ORAS and update its profile.\n");
