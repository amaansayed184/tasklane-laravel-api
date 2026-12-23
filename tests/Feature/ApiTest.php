<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function as(string $key): self
    {
        return $this->actingAs(User::where('email', $key.'@tasklane.test')->firstOrFail(), 'sanctum');
    }

    public function test_auth_envelope_token_and_registration_role(): void
    {
        $this->get('/api/tasks')->assertUnauthorized()->assertJsonStructure(['message', 'errors', 'data']);
        $user = ['name' => 'Riley', 'email' => 'riley@example.test', 'password' => 'FixtureOnly9!'];
        $this->postJson('/api/register', $user + ['role' => 'ADMIN'])->assertUnprocessable();
        $this->postJson('/api/login', $user)->assertUnauthorized();
        $token = $this->postJson('/api/register', $user)->assertCreated()->assertJsonPath('data.user.role', 'USER')
            ->assertJsonMissingPath('data.user.password')->json('data.token');
        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_user_sees_only_assigned_tasks_even_on_project_detail(): void
    {
        $this->as('sam');
        $this->getJson('/api/tasks')->assertOk()->assertJsonCount(4, 'data');
        $project = Project::whereName('Website launch')->first();
        $this->getJson('/api/projects/'.$project->id)->assertJsonCount(2, 'data.tasks');
        $other = Task::whereTitle('Write release notes')->first();
        $this->getJson('/api/tasks/'.$other->id)->assertNotFound();
        $this->patchJson("/api/tasks/$other->id/status", ['status' => 'DONE'])->assertNotFound();
        $this->getJson('/api/users')->assertForbidden();
        $this->postJson('/api/projects', [])->assertForbidden();
        $this->postJson("/api/projects/$project->id/tasks", [])->assertForbidden();
        $this->putJson("/api/tasks/$other->id", [])->assertForbidden();
    }

    public function test_admin_can_edit_and_reassign_and_delete_only_empty_projects(): void
    {
        $this->as('admin');
        $p = $this->postJson('/api/projects', ['name' => 'Alpha', 'description' => 'Alpha project'])->assertCreated()->json('data.id');
        $this->putJson("/api/projects/$p", ['name' => 'Delta', 'description' => 'Edited'])->assertOk();
        $this->as('sam')->getJson("/api/projects/$p")->assertNotFound();
        $this->as('admin');
        $t = ['title' => 'One', 'description' => 'First', 'priority' => 'HIGH', 'due_date' => today()->toDateString(),
            'assigned_user_id' => User::whereEmail('sam@tasklane.test')->value('id')];
        $this->postJson("/api/projects/$p/tasks", ['due_date' => '2020-01-01'] + $t)->assertUnprocessable();
        $this->postJson("/api/projects/$p/tasks", ['assigned_user_id' => auth()->id()] + $t)->assertUnprocessable();
        $this->postJson("/api/projects/$p/tasks", ['status' => 'DONE'] + $t)->assertUnprocessable();
        $id = $this->postJson("/api/projects/$p/tasks", $t)->assertCreated()->assertJsonPath('data.status', 'TODO')->json('data.id');
        $this->deleteJson("/api/projects/$p")->assertConflict();
        $this->postJson("/api/tasks/$id/close")->assertConflict();
        $t['assigned_user_id'] = User::whereEmail('jo@tasklane.test')->value('id');
        $this->putJson("/api/tasks/$id", $t)->assertOk();
        $this->as('sam')->patchJson("/api/tasks/$id/status", ['status' => 'DONE'])->assertNotFound();
        $empty = Project::create(['name' => 'Empty', 'description' => 'Temporary']);
        $this->as('admin')->deleteJson("/api/projects/$empty->id")->assertOk();
    }

    public function test_due_today_and_done_locks(): void
    {
        $t = Task::whereTitle('Audit button states')->first();
        $url = "/api/tasks/$t->id/status";
        $this->as('sam')->patchJson($url, ['status' => 'IN_PROGRESS', 'expected_status' => 'TODO'])->assertOk();
        $this->patchJson($url, ['status' => 'DONE', 'expected_status' => 'TODO'])->assertConflict();
        $this->patchJson($url, ['status' => 'DONE', 'priority' => 'HIGH'])->assertUnprocessable();
        $this->patchJson($url, ['status' => 'DONE'])->assertOk();
        $this->patchJson($url, ['status' => 'TODO'])->assertConflict();
    }

    public function test_no_late_edits_before_worker_and_no_reopening_after_close(): void
    {
        $t = Task::whereTitle('Audit button states')->first();
        $t->due_date = today()->subDay();
        $t->save();
        $url = "/api/tasks/$t->id";
        $this->as('sam')->patchJson("$url/status", ['status' => 'DONE'])->assertConflict();
        $this->assertSame('TODO', $t->refresh()->status);
        $t->status = 'OVERDUE';
        $t->save();
        $this->patchJson("$url/status", ['status' => 'IN_PROGRESS'])->assertConflict();
        $this->patchJson("$url/status", ['status' => 'CLOSED'])->assertUnprocessable();
        $this->postJson("$url/close")->assertForbidden();
        $this->as('admin')->postJson("$url/close")->assertOk()->assertJsonPath('data.status', 'CLOSED');
        $this->postJson("$url/close")->assertConflict();
        $this->as('sam')->patchJson("$url/status",['status' => 'TODO'])->assertConflict();
    }
}
