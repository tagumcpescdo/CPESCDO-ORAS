<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Config;
use App\Core\Request;
use App\Exceptions\ForbiddenException;
use App\Middleware\CorsMiddleware;
use PHPUnit\Framework\TestCase;

final class CorsMiddlewareTest extends TestCase
{
    public function testConfiguredOriginIsAllowed(): void
    {
        $cors = new CorsMiddleware(new Config([
            'APP_ENV' => 'production',
            'APP_ALLOWED_ORIGIN' => 'https://app.example',
        ]));

        self::assertFalse($cors->apply($this->request('https://app.example')));
    }

    public function testExplicitAdditionalOriginIsAllowedWithoutAllowingSimilarHosts(): void
    {
        $cors = new CorsMiddleware(new Config([
            'APP_ENV' => 'production',
            'APP_ALLOWED_ORIGIN' => 'http://localhost:5173',
            'APP_ALLOWED_ORIGINS' => 'https://forwarded.example, https://preview.example',
        ]));

        self::assertFalse($cors->apply($this->request('https://forwarded.example')));

        try {
            $cors->apply($this->request('https://forwarded.example.attacker.invalid'));
            self::fail('A hostname that only shares an allowed prefix must be rejected.');
        } catch (ForbiddenException) {
            self::assertTrue(true);
        }
    }

    public function testLoopbackOriginsAreAllowedOnlyInDevelopment(): void
    {
        $developmentCors = new CorsMiddleware(new Config([
            'APP_ENV' => 'development',
            'APP_ALLOWED_ORIGIN' => 'http://localhost:5173',
        ]));
        self::assertFalse($developmentCors->apply($this->request('http://localhost')));
        self::assertFalse($developmentCors->apply($this->request('http://127.0.0.1:5500')));
        self::assertFalse($developmentCors->apply($this->request('http://[::1]:5173')));

        $productionCors = new CorsMiddleware(new Config([
            'APP_ENV' => 'production',
            'APP_ALLOWED_ORIGIN' => 'http://localhost:5173',
        ]));
        try {
            $productionCors->apply($this->request('http://localhost'));
            self::fail('Production must reject unconfigured origins.');
        } catch (ForbiddenException) {
            self::assertTrue(true);
        }
    }

    public function testDevelopmentDoesNotAllowNonLoopbackOrigins(): void
    {
        $cors = new CorsMiddleware(new Config([
            'APP_ENV' => 'development',
            'APP_ALLOWED_ORIGIN' => 'http://localhost:5173',
        ]));

        $this->expectException(ForbiddenException::class);
        $cors->apply($this->request('http://localhost.example'));
    }

    private function request(string $origin): Request
    {
        return new Request('GET', '/', [], ['Origin' => $origin], '', '127.0.0.1');
    }
}
