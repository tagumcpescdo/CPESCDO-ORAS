<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\AdminAccountService;

final class AdminAccountController
{
    public function __construct(private readonly AdminAccountService $accounts)
    {
    }

    public function list(int $actorId): Response
    {
        return Response::success(['accounts' => $this->accounts->list($actorId)]);
    }

    public function create(Request $request, int $actorId): Response
    {
        $id = $this->accounts->create($request->json(), $actorId, $request->ip());
        return Response::success(['id' => $id], 'Division-head account created.', 201);
    }

    public function update(Request $request, int $actorId): Response
    {
        $this->accounts->update($request->json(), $actorId, $request->ip());
        return Response::success(null, 'Admin account updated.');
    }

    public function delete(Request $request, int $actorId): Response
    {
        if (array_diff($request->queryKeys(), ['id']) !== []) {
            throw new ValidationException('Choose a valid admin account.');
        }
        $id = filter_var($request->query('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ValidationException('Choose a valid admin account.');
        }
        $this->accounts->delete($id, $actorId, $request->ip());
        return Response::success(null, 'Admin account deleted.');
    }
}
