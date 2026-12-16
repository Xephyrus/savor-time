<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TableListRequest;
use App\Http\Requests\TransferTableRequest;
use App\Models\DiningTable;
use App\Models\User;
use App\Services\Tables\TableService;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StoreTableController extends Controller
{
    public function __construct(private readonly TableService $tables) {}

    public function index(TableListRequest $request): JsonResponse
    {
        return ApiResponse::success($this->tables->list($this->user($request), $request->validated()));
    }

    public function clean(Request $request, DiningTable $table): JsonResponse
    {
        return ApiResponse::success(
            $this->tables->clean($this->user($request), $table),
            '桌台已清台',
        );
    }

    public function open(Request $request, DiningTable $table): JsonResponse
    {
        return ApiResponse::success(
            $this->tables->open($this->user($request), $table),
            '桌台已开台',
        );
    }

    public function transfer(TransferTableRequest $request, DiningTable $table): JsonResponse
    {
        return ApiResponse::success(
            $this->tables->transfer(
                $this->user($request),
                $table,
                (int) $request->validated('target_table_id'),
            ),
            '桌台已转台',
        );
    }

    public function merge(TransferTableRequest $request, DiningTable $table): JsonResponse
    {
        return ApiResponse::success(
            $this->tables->merge(
                $this->user($request),
                $table,
                (int) $request->validated('target_table_id'),
            ),
            '桌台已并台',
        );
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }
}
