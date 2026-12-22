<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Session;
use App\Exceptions\ForbiddenException;
use App\Exceptions\UnauthorizedException;
use App\Middleware\AdminAuthMiddleware;
use App\Models\Admin;
use App\Repositories\AdminRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class AdminAuthMiddlewareTest extends TestCase
{
    private ?Session $session = null;

    protected function tearDown(): void
    {
        $this->session?->destroy();
    }

    public function testDivisionHeadIsDeniedSuperadminOperations(): void
    {
        $this->session = new Session();
        $this->session->login(4, 'head', 'Division Head', 'division_head');
        $admins = $this->createMock(AdminRepositoryInterface::class);
        $admins->method('findById')->with(4)->willReturn(new Admin(
            4,
            'head',
            password_hash('a-long-enough-password', PASSWORD_BCRYPT),
            'Division Head',
            'division_head'
        ));

        $this->expectException(ForbiddenException::class);
        (new AdminAuthMiddleware($this->session, $admins))->requireSuperadmin();
    }

    public function testDisabledAdminLosesExistingSessionAccess(): void
    {
        $this->session = new Session();
        $this->session->login(4, 'head', 'Division Head', 'division_head');
        $admins = $this->createMock(AdminRepositoryInterface::class);
        $admins->method('findById')->with(4)->willReturn(new Admin(
            4,
            'head',
            password_hash('a-long-enough-password', PASSWORD_BCRYPT),
            'Division Head',
            'division_head',
            false
        ));

        $this->expectException(UnauthorizedException::class);
        (new AdminAuthMiddleware($this->session, $admins))->requireAdmin();
    }
}
