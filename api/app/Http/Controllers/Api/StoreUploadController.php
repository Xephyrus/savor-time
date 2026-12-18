<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUploadRequest;
use App\Services\Uploads\StoreUploadService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

final class StoreUploadController extends Controller
{
    public function __construct(private readonly StoreUploadService $uploads) {}

    public function store(StoreUploadRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var UploadedFile $file */
        $file = $request->file('file');

        return ApiResponse::success(
            $this->uploads->upload(
                $this->authenticatedUser($request),
                (int) $data['store_id'],
                (string) $data['purpose'],
                $file,
            ),
            '图片已上传',
            201,
        );
    }
}
