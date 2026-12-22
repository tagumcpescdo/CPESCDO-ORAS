<?php
declare(strict_types=1);

namespace App\Core;

use App\Controllers\AuthController;
use App\Controllers\AdminRequestController;
use App\Controllers\AdminUsersController;
use App\Controllers\BookingController;
use App\Controllers\ClientAuthController;
use App\Controllers\FileController;
use App\Controllers\NotificationController;
use App\Controllers\ServiceController;
use App\Controllers\ScheduleController;
use App\Middleware\AdminAuthMiddleware;
use App\Middleware\ClientAuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\SecurityHeadersMiddleware;

final class Application
{
    /** Creates the configured API application. */
    public function __construct(
        private readonly Router $router,
        private readonly CorsMiddleware $cors,
        private readonly SecurityHeadersMiddleware $securityHeaders,
        private readonly Config $config
    ) {
    }

    /** Applies request middleware and dispatches a JSON response. */
    public function handle(): void
    {
        $this->securityHeaders->apply();
        try {
            $request = Request::fromGlobals();
            if ($this->cors->apply($request)) {
                Response::noContent()->send();
                return;
            }
            $this->router->dispatch($request)->send();
        } catch (\Throwable $error) {
            (new ErrorHandler($this->config))->handle($error);
        }
    }

    /** Composes controllers, services, repositories, and middleware. */
    public static function create(Config $config): self
    {
        $database = Database::connect($config);
        $validator = new Validator();
        $session = new Session();
        $clientSession = new ClientSession();
        $scheduleRepository = new \App\Repositories\ScheduleRepository($database);
        $clientRepository = new \App\Repositories\ClientRepository($database);
        $bookingRepository = new \App\Repositories\BookingRepository($database);
        $notificationRepository = new \App\Repositories\NotificationRepository($database);
        $serviceRepository = new \App\Repositories\ServiceRepository($database);
        $adminRepository = new \App\Repositories\AdminRepository($database);
        $auditRepository = new \App\Repositories\AuditLogRepository($database);
        $attemptRepository = new \App\Repositories\LoginAttemptRepository($database);
        $rateRepository = new \App\Repositories\RateLimitRepository($database);

        $scheduleService = new \App\Services\ScheduleService($scheduleRepository, $database, $auditRepository);
        $firebaseIdentityVerifier = new \App\Services\FirebaseIdentityVerifier($config);
        $authService = new \App\Services\AuthService(
            $adminRepository,
            $attemptRepository,
            $auditRepository,
            $session
        );
        $adminAccountService = new \App\Services\AdminAccountService($adminRepository, $auditRepository);
        $adminAccountController = new \App\Controllers\AdminAccountController($adminAccountService);
        $scheduleController = new ScheduleController($scheduleService, $validator);
        $authController = new AuthController($authService, $session);

        $adminAuth = new AdminAuthMiddleware($session, $adminRepository);
        $clientAuth = new ClientAuthMiddleware($clientSession);
        $csrf = new CsrfMiddleware($session);
        $clientCsrf = new \App\Middleware\ClientCsrfMiddleware($clientSession);
        $rateLimit = new RateLimitMiddleware($rateRepository);
        $router = new Router();

        $notifications = new \App\Services\NotificationService($notificationRepository);
        $storage = new \App\Services\FileStorageService($config);
        $decisionEmailService = new \App\Services\BookingDecisionEmailService($config);
        $bookingService = new \App\Services\BookingService(
            $database,
            $bookingRepository,
            $serviceRepository,
            $storage,
            $notifications,
            $auditRepository,
            $decisionEmailService
        );
        $bookingController = new BookingController($bookingService, $validator);
        $adminRequestController = new AdminRequestController(
            $bookingService,
            new \App\Services\CareerConfirmationLetterService()
        );
        $adminUsersController = new AdminUsersController($clientRepository);
        $notificationController = new NotificationController($notifications);
        $serviceController = new ServiceController($serviceRepository);
        $clientAuthService = new \App\Services\ClientAuthService($clientRepository, $attemptRepository, $auditRepository, $clientSession);
        $passwordResetRepository = new \App\Repositories\ClientPasswordResetRepository($database);
        $passwordResetService = new \App\Services\ClientPasswordResetService($clientRepository, $passwordResetRepository, $config);
        $emailChallengeService = new \App\Services\ClientEmailChallengeService($config, $clientSession);
        $clientAuthController = new ClientAuthController(
            $clientAuthService,
            $clientSession,
            $clientRepository,
            $passwordResetService,
            $firebaseIdentityVerifier,
            $emailChallengeService
        );
        $fileController = new FileController($bookingService, $storage, $adminAuth, $clientSession);

        $router->add('GET', '/schedules/list.php', static function (Request $request) use ($scheduleController, $adminAuth, $clientSession, $rateLimit): Response {
            $public = $request->query('public') === '1';
            $clientId = null;
            if ($public) {
                $rateLimit->enforce('schedules.list', $request->ip());
                if ($clientSession->isAuthenticated()) {
                    $clientId = $clientSession->clientId();
                }
            } else {
                $adminAuth->requireAdmin();
            }
            return $scheduleController->list($request, $public, $clientId);
        });
        $router->add('GET', '/schedules/day.php', static function (Request $request) use ($scheduleController, $adminAuth, $clientSession, $rateLimit): Response {
            $public = $request->query('public') === '1';
            $clientId = null;
            if ($public) {
                $rateLimit->enforce('schedules.day', $request->ip());
                if ($clientSession->isAuthenticated()) {
                    $clientId = $clientSession->clientId();
                }
            } else {
                $adminAuth->requireAdmin();
            }
            return $scheduleController->day($request, $public, $clientId);
        });
        $router->add('GET', '/schedules/suggestions.php', static function (Request $request) use ($scheduleController, $rateLimit): Response {
            $rateLimit->enforce('schedules.suggestions', $request->ip());
            return $scheduleController->suggestions($request);
        });
        $router->add('GET', '/schedules/notifications.php', static function (Request $request) use ($scheduleController, $rateLimit): Response {
            $rateLimit->enforce('schedules.notifications', $request->ip());
            return $scheduleController->notifications($request);
        });
        $router->add('POST', '/schedules/create.php', static function (Request $request) use ($scheduleController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireAdmin();
            $csrf->verify($request);
            return $scheduleController->create($request, $adminId);
        });
        $router->add('PUT', '/schedules/update.php', static function (Request $request) use ($scheduleController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireAdmin();
            $csrf->verify($request);
            return $scheduleController->update($request, $adminId);
        });
        $router->add('DELETE', '/schedules/delete.php', static function (Request $request) use ($scheduleController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireAdmin();
            $csrf->verify($request);
            return $scheduleController->delete($request, $adminId);
        });
        $router->add('GET', '/auth/csrf.php', static fn(Request $request): Response => $authController->csrf());
        $router->add('GET', '/auth/me.php', static fn(Request $request): Response => $authController->me());
        $router->add('POST', '/auth/login.php', static function (Request $request) use ($authController, $csrf, $rateLimit): Response {
            $rateLimit->enforce('auth.login', $request->ip(), 10);
            $csrf->verify($request);
            return $authController->login($request);
        });
        $router->add('POST', '/auth/logout.php', static function (Request $request) use ($authController, $adminAuth, $csrf): Response {
            $adminAuth->requireAdmin();
            $csrf->verify($request);
            return $authController->logout($request);
        });

        $router->add('GET', '/auth/client/csrf.php', static fn(Request $request): Response => $clientAuthController->csrf());
        $router->add('GET', '/auth/client/me.php', static fn(Request $request): Response => $clientAuthController->me());
        $router->add('POST', '/auth/client/register.php', static function (Request $request) use ($clientAuthController, $clientCsrf, $rateLimit): Response {
            $rateLimit->enforce('client.register', $request->ip(), 5);
            $rateLimit->enforce('client.auth-code.issue', $request->ip(), 30, 900);
            $clientCsrf->verify($request);
            return $clientAuthController->register($request);
        });
        $router->add('POST', '/auth/client/login.php', static function (Request $request) use ($clientAuthController, $clientCsrf, $rateLimit): Response {
            $rateLimit->enforce('client.login', $request->ip(), 10);
            $rateLimit->enforce('client.auth-code.issue', $request->ip(), 30, 900);
            $clientCsrf->verify($request);
            return $clientAuthController->login($request);
        });
        $router->add('POST', '/auth/client/google.php', static function (Request $request) use ($clientAuthController, $clientCsrf, $rateLimit): Response {
            $rateLimit->enforce('client.google', $request->ip(), 10);
            $rateLimit->enforce('client.auth-code.issue', $request->ip(), 30, 900);
            $clientCsrf->verify($request);
            return $clientAuthController->googleLogin($request);
        });
        $router->add('POST', '/auth/client/verify-email-code.php', static function (Request $request) use ($clientAuthController, $clientCsrf, $rateLimit): Response {
            $rateLimit->enforce('client.auth-code.verify', $request->ip(), 15, 900);
            $clientCsrf->verify($request);
            return $clientAuthController->verifyEmailCode($request);
        });
        $router->add('POST', '/auth/client/resend-email-code.php', static function (Request $request) use ($clientAuthController, $clientCsrf, $rateLimit): Response {
            $rateLimit->enforce('client.auth-code.resend', $request->ip(), 3, 900);
            $clientCsrf->verify($request);
            return $clientAuthController->resendEmailCode($request);
        });
        $router->add('POST', '/auth/client/password-reset/request.php', static function (Request $request) use ($clientAuthController, $clientCsrf, $rateLimit, $passwordResetService): Response {
            $clientCsrf->verify($request);
            $bucket = $passwordResetService->isLocalTestMode($request->ip())
                ? 'client.password-reset.local-test'
                : 'client.password-reset.request';
            $rateLimit->enforce($bucket, $request->ip(), 5, 900);
            return $clientAuthController->requestPasswordReset($request);
        });
        $router->add('POST', '/auth/client/password-reset/complete.php', static function (Request $request) use ($clientAuthController, $clientCsrf, $rateLimit, $passwordResetService): Response {
            $clientCsrf->verify($request);
            $bucket = $passwordResetService->isLocalTestMode($request->ip())
                ? 'client.password-reset.local-complete'
                : 'client.password-reset.complete';
            $rateLimit->enforce($bucket, $request->ip(), 10);
            return $clientAuthController->completePasswordReset($request);
        });
        $router->add('POST', '/auth/client/logout.php', static function (Request $request) use ($clientAuthController, $clientAuth, $clientCsrf): Response {
            $clientAuth->requireClient();
            $clientCsrf->verify($request);
            return $clientAuthController->logout($request);
        });
        $router->add('GET', '/services/list.php', static fn(Request $request): Response => $serviceController->services($request));
        $router->add('GET', '/meeting-types/list.php', static fn(Request $request): Response => $serviceController->meetingTypes($request));
        $router->add('POST', '/bookings/create.php', static function (Request $request) use ($bookingController, $clientAuth, $clientCsrf, $rateLimit): Response {
            $clientId = $clientAuth->requireClient();
            $clientCsrf->verify($request);
            $rateLimit->enforce('bookings.create', $request->ip(), 15);
            return $bookingController->create($request, $clientId);
        });
        $router->add('POST', '/bookings/update.php', static function (Request $request) use ($bookingController, $clientAuth, $clientCsrf, $rateLimit): Response {
            $clientId = $clientAuth->requireClient();
            $clientCsrf->verify($request);
            $rateLimit->enforce('bookings.update', $request->ip(), 15);
            return $bookingController->update($request, $clientId);
        });
        $router->add('POST', '/bookings/prebook-submit.php', static function (Request $request) use ($bookingController, $clientAuth, $clientCsrf, $rateLimit): Response {
            $clientId = $clientAuth->requireClient();
            $clientCsrf->verify($request);
            $rateLimit->enforce('bookings.prebook-submit', $request->ip(), 15);
            return $bookingController->submitPrebooking($request, $clientId);
        });
        $router->add('GET', '/bookings/mine.php', static fn(Request $request): Response => $bookingController->mine($clientAuth->requireClient()));
        $router->add('POST', '/bookings/cancel.php', static function (Request $request) use ($bookingController, $clientAuth, $clientCsrf): Response {
            $clientId = $clientAuth->requireClient();
            $clientCsrf->verify($request);
            return $bookingController->cancel($request, $clientId);
        });
        $router->add('GET', '/admin/requests/list.php', static function (Request $request) use ($adminRequestController, $adminAuth, $session): Response {
            $adminAuth->requireAdmin();
            return $adminRequestController->list($request, $session->role() === 'superadmin');
        });
        $router->add('GET', '/admin/requests/detail.php', static function (Request $request) use ($adminRequestController, $adminAuth, $session): Response {
            $adminAuth->requireAdmin();
            return $adminRequestController->detail($request, $session->role() === 'superadmin');
        });
        $router->add('GET', '/admin/requests/counts.php', static function (Request $request) use ($adminRequestController, $adminAuth): Response {
            $adminAuth->requireAdmin();
            return $adminRequestController->pendingCounts($request);
        });
        $router->add('GET', '/admin/users/list.php', static function (Request $request) use ($adminUsersController, $adminAuth): Response {
            $adminAuth->requireAdmin();
            return $adminUsersController->list($request);
        });
        $router->add('GET', '/admin/accounts/list.php', static function (Request $request) use ($adminAccountController, $adminAuth): Response {
            $adminId = $adminAuth->requireSuperadmin();
            return $adminAccountController->list($adminId);
        });
        $router->add('POST', '/admin/accounts/create.php', static function (Request $request) use ($adminAccountController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireSuperadmin();
            $csrf->verify($request);
            return $adminAccountController->create($request, $adminId);
        });
        $router->add('PUT', '/admin/accounts/update.php', static function (Request $request) use ($adminAccountController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireSuperadmin();
            $csrf->verify($request);
            return $adminAccountController->update($request, $adminId);
        });
        $router->add('DELETE', '/admin/accounts/delete.php', static function (Request $request) use ($adminAccountController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireSuperadmin();
            $csrf->verify($request);
            return $adminAccountController->delete($request, $adminId);
        });
        $router->add('POST', '/admin/requests/approve.php', static function (Request $request) use ($adminRequestController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireAdmin();
            $csrf->verify($request);
            return $adminRequestController->review($request, $adminId, 'approved');
        });
        $router->add('POST', '/admin/requests/reject.php', static function (Request $request) use ($adminRequestController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireAdmin();
            $csrf->verify($request);
            return $adminRequestController->review($request, $adminId, 'rejected');
        });
        $router->add('POST', '/admin/requests/request-details.php', static function (Request $request) use ($adminRequestController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireAdmin();
            $csrf->verify($request);
            return $adminRequestController->requestClientDetails($request, $adminId);
        });
        $router->add('POST', '/admin/requests/prebook.php', static function (Request $request) use ($adminRequestController, $adminAuth, $csrf): Response {
            $adminId = $adminAuth->requireAdmin();
            $csrf->verify($request);
            return $adminRequestController->prebook($request, $adminId);
        });
        $router->add('POST', '/admin/requests/noc.php', static function (Request $request) use ($adminRequestController, $adminAuth, $csrf): Response {
            $adminAuth->requireAdmin();
            $csrf->verify($request);
            return $adminRequestController->recruitmentNoc($request);
        });
        $router->add('GET', '/notifications/list.php', static function (Request $request) use ($notificationController, $adminAuth, $clientAuth): Response {
            $recipientType = $request->query('recipient_type');
            if (array_diff($request->queryKeys(), ['recipient_type']) !== []) {
                throw new \App\Exceptions\ValidationException('Choose a valid notification recipient.');
            }
            if ($recipientType === 'admin') {
                $adminId = $adminAuth->requireAdmin();
                return $notificationController->list('admin', $adminId);
            }
            if ($recipientType === 'client') {
                $clientId = $clientAuth->requireClient();
                return $notificationController->list('client', $clientId);
            }
            throw new \App\Exceptions\ValidationException('Choose a valid notification recipient.');
        });
        $router->add('POST', '/notifications/read.php', static function (Request $request) use ($notificationController, $adminAuth, $clientAuth, $csrf, $clientCsrf): Response {
            $recipientType = $request->query('recipient_type');
            if (array_diff($request->queryKeys(), ['recipient_type']) !== []) {
                throw new \App\Exceptions\ValidationException('Choose a valid notification recipient.');
            }
            if ($recipientType === 'admin') {
                $adminId = $adminAuth->requireAdmin();
                $csrf->verify($request);
                return $notificationController->read($request, 'admin', $adminId);
            }
            if ($recipientType === 'client') {
                $clientId = $clientAuth->requireClient();
                $clientCsrf->verify($request);
                return $notificationController->read($request, 'client', $clientId);
            }
            throw new \App\Exceptions\ValidationException('Choose a valid notification recipient.');
        });
        $router->add('GET', '/files/download.php', static fn(Request $request): Response => $fileController->download($request));
        $router->add('GET', '/files/preview.php', static fn(Request $request): Response => $fileController->preview($request));
        $router->add('GET', '/files/receipt.php', static fn(Request $request): Response => $fileController->receipt($request));

        return new self($router, new CorsMiddleware($config), new SecurityHeadersMiddleware(), $config);
    }
}
