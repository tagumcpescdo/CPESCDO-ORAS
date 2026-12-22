<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AppException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AdminRepositoryInterface;
use App\Repositories\AuditLogRepositoryInterface;

final class AdminAccountService
{
    private const DIVISIONS = ['career', 'employment', 'training', 'planning'];

    public function __construct(
        private readonly AdminRepositoryInterface $admins,
        private readonly AuditLogRepositoryInterface $auditLog
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(int $actorId): array
    {
        return array_map(function (array $admin) use ($actorId): array {
            $id = (int)$admin['id'];
            $isSuperadmin = $admin['role'] === 'superadmin';
            $admin['id'] = $id;
            $admin['is_active'] = (bool)$admin['is_active'];
            $admin['is_self'] = $id === $actorId;
            $admin['can_edit'] = !$isSuperadmin || $admin['is_self'];
            $admin['can_disable'] = !$isSuperadmin;
            $admin['can_delete'] = !$isSuperadmin && !$this->admins->hasReferences($id);
            return $admin;
        }, $this->admins->listAccounts());
    }

    /** Creates a division-head account after validating its initial credentials. */
    public function create(array $input, int $actorId, string $ip): int
    {
        $profile = $this->validateProfile($input, true, true);
        $password = $this->validatePassword($input['password'] ?? null, true);
        if ($this->admins->usernameExists($profile['username'])) {
            throw new ValidationException('That username is already in use.');
        }

        $id = $this->admins->createDivisionHead(
            $profile['username'],
            $profile['full_name'],
            $this->hashPassword($password),
            $profile['division']
        );
        $this->auditLog->record($actorId, 'admin.account.create', $id, $ip);
        return $id;
    }

    /** Updates a division-head profile or the current superadmin's own profile. */
    public function update(array $input, int $actorId, string $ip): void
    {
        if (!is_int($input['id'] ?? null) || $input['id'] < 1) {
            throw new ValidationException('Choose a valid admin account.');
        }
        $id = $input['id'];
        $admin = $this->admins->findById($id);
        if ($admin === null) {
            throw new NotFoundException('Admin account not found.');
        }
        $isSelf = $id === $actorId;
        if ($admin->role() !== 'division_head' && !$isSelf) {
            throw new ForbiddenException('You can only edit a division head or your own account.');
        }

        $profile = $this->validateProfile($input, false, $admin->role() === 'division_head');
        $password = $this->validatePassword($input['password'] ?? '', false);
        $active = $input['isActive'] ?? null;
        if (!is_bool($active)) {
            throw new ValidationException('Choose whether this admin account is active.');
        }
        if ($isSelf && !$active) {
            throw new ValidationException('You cannot deactivate your own superadmin account.');
        }
        if ($this->admins->usernameExists($profile['username'], $id)) {
            throw new ValidationException('That username is already in use.');
        }
        $this->admins->updateAccount(
            $id,
            $profile['username'],
            $profile['full_name'],
            $password === '' ? null : $this->hashPassword($password),
            $active,
            $profile['division']
        );
        $this->auditLog->record($actorId, $active ? 'admin.account.update' : 'admin.account.disable', $id, $ip);
    }

    /** Deletes an unused division-head account while preserving referenced history. */
    public function delete(int $id, int $actorId, string $ip): void
    {
        $admin = $this->admins->findById($id);
        if ($admin === null) {
            throw new NotFoundException('Admin account not found.');
        }
        if ($admin->role() !== 'division_head' || $id === $actorId) {
            throw new ForbiddenException('Superadmin accounts cannot be deleted.');
        }
        if ($this->admins->hasReferences($id)) {
            throw new AppException('This account has booking or audit history and can only be deactivated.', 409);
        }
        if (!$this->admins->deleteDivisionHead($id)) {
            if ($this->admins->hasReferences($id)) {
                throw new AppException('This account has booking or audit history and can only be deactivated.', 409);
            }
            throw new AppException('The admin account could not be deleted. Refresh the page and try again.', 409);
        }
        $this->auditLog->record($actorId, 'admin.account.delete', $id, $ip);
    }

    /**
     * @return array{username:string,full_name:string,division:string}
     */
    private function validateProfile(array $input, bool $creating, bool $requireDivision): array
    {
        $allowed = $creating
            ? ['username', 'fullName', 'password', 'division']
            : ['id', 'username', 'fullName', 'password', 'isActive', 'division'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw new ValidationException('The admin account details are invalid.');
        }
        $username = trim(is_string($input['username'] ?? null) ? $input['username'] : '');
        $fullName = trim(is_string($input['fullName'] ?? null) ? $input['fullName'] : '');
        $division = strtolower(trim(is_string($input['division'] ?? null) ? $input['division'] : ''));
        if (preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username) !== 1) {
            throw new ValidationException('Username must be 3 to 50 characters and use letters, numbers, dots, underscores, or hyphens.');
        }
        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            throw new ValidationException('Enter a full name between 2 and 150 characters.');
        }
        if ($requireDivision && !in_array($division, self::DIVISIONS, true)) {
            throw new ValidationException('Choose Career, Employment, Training, or Planning Division.');
        }
        if (!$requireDivision && $division !== '') {
            throw new ValidationException('Superadmin accounts do not belong to a division.');
        }
        return [
            'username' => $username,
            'full_name' => $fullName,
            'division' => $division,
        ];
    }

    private function validatePassword(mixed $password, bool $required): string
    {
        if (!is_string($password)) {
            throw new ValidationException('Enter a valid admin password.');
        }
        if (!$required && $password === '') {
            return '';
        }
        if (strlen($password) < 12 || strlen($password) > 72) {
            throw new ValidationException('Admin passwords must be between 12 and 72 characters.');
        }
        return $password;
    }

    private function hashPassword(string $password): string
    {
        $algorithm = defined('PASSWORD_ARGON2ID') ? constant('PASSWORD_ARGON2ID') : PASSWORD_BCRYPT;
        $options = $algorithm === PASSWORD_BCRYPT ? ['cost' => 12] : [];
        $hash = password_hash($password, $algorithm, $options);
        if (!is_string($hash)) {
            throw new AppException('The admin password could not be securely stored.', 500);
        }
        return $hash;
    }
}
