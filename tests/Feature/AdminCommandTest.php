<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_console_creates_a_new_admin_and_refuses_to_overwrite_an_account(): void
    {
        $password = bin2hex(random_bytes(14));
        foreach ([0, 1] as $exit) {
            $this->artisan('tasklane:admin')
                ->expectsQuestion('Name', 'Team Lead')
                ->expectsQuestion('Email', 'lead@example.test')
                ->expectsQuestion('Password (12 to 72 characters)', $password)
                ->expectsQuestion('Confirm password', $password)
                ->assertExitCode($exit)->run();
        }
        $user = User::sole();
        $this->assertTrue($user->isAdmin());
        $this->assertTrue(Hash::check($password, $user->password));
    }
}
