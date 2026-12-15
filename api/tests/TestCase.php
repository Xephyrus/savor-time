<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Services\Auth\JwtService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function apiActingAs(User $user): static
    {
        $tokens = app(JwtService::class)->issueTokenPair($user);

        return $this->withToken($tokens['access_token']);
    }
}
