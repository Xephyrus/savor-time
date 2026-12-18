<?php

declare(strict_types=1);

namespace App\Services\Uploads;

use App\Enums\StorePermission;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class StoreUploadService
{
    public function __construct(private readonly StoreAccessService $access) {}

    /**
     * @return array{url: string, path: string, purpose: string}
     */
    public function upload(User $user, int $storeId, string $purpose, UploadedFile $file): array
    {
        $this->access->authorizeAny(
            $user,
            $storeId,
            StorePermission::MenuManage,
            StorePermission::MarketingManage,
        );

        $extension = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin'));
        $directory = sprintf('uploads/%d/%s/%s', $storeId, $purpose, now()->format('Ymd'));
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = $file->storeAs($directory, $filename, 'public');
        $relativeUrl = Storage::disk('public')->url($path);
        $url = str_starts_with($relativeUrl, 'http://') || str_starts_with($relativeUrl, 'https://')
            ? $relativeUrl
            : rtrim((string) config('app.url'), '/').'/'.ltrim($relativeUrl, '/');

        return [
            'url' => $url,
            'path' => $path,
            'purpose' => $purpose,
        ];
    }
}
