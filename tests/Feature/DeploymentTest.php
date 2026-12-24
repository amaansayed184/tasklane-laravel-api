<?php

namespace Tests\Feature;

use App\Http\Controllers\OverdueController;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DeploymentTest extends TestCase
{
    public function test_api_overview_is_public_without_exposing_any_task_data(): void
    {
        $this->getJson('/api')->assertOk()->assertJsonPath('data.service', 'Tasklane API')
            ->assertJsonPath('data.login', 'POST /api/login')->assertJsonMissingPath('data.tasks');
        $this->getJson('/api/tasks')->assertUnauthorized();
    }

    public function test_worker_requires_its_own_secret(): void
    {
        Route::post('api/jobs/test-overdue', OverdueController::class);
        config(['overdue.token' => null]);
        $this->postJson('/api/jobs/test-overdue')->assertUnauthorized();
        config(['overdue.token' => str_repeat('a', 64)]);
        $this->withToken('unrelated-token')->postJson('/api/jobs/test-overdue')->assertUnauthorized();
    }
}
