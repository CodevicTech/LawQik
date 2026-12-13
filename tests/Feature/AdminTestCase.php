<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function adminUser(array $attributes = []): User
    {
        return $this->userWithRoles(['admin'], array_merge([
            'account_type' => 'staff',
            'email' => 'admin@example.test',
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function staffUser(array $attributes = []): User
    {
        return $this->userWithRoles(['staff'], array_merge([
            'account_type' => 'staff',
            'email' => 'staff@example.test',
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function financeUser(array $attributes = []): User
    {
        return $this->userWithRoles(['finance'], array_merge([
            'account_type' => 'staff',
            'email' => 'finance@example.test',
        ], $attributes));
    }
}
