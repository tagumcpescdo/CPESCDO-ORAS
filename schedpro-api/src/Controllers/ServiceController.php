<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\ServiceRepositoryInterface;

final class ServiceController
{
    public function __construct(private readonly ServiceRepositoryInterface $catalogue)
    {
    }

    public function services(Request $request): Response
    {
        return Response::success($this->catalogue->listActiveServices());
    }

    public function meetingTypes(Request $request): Response
    {
        return Response::success($this->catalogue->listActiveMeetingTypes());
    }
}
