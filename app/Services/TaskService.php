<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TaskService
{
    public function create(int $projectId, array $data): Task
    {
        return DB::transaction(function () use ($projectId, $data) {
            $project = Project::lockForUpdate()->findOrFail($projectId);
            $this->assertDate($data);

            return $project->tasks()->create($data)->refresh();
        }, 3);
    }

    // Authorize on the locked version. Do not trust the assignee/status observed by a previous read.
    private function mutate(User $actor, int $id, callable $change): Task
    {
        return DB::transaction(function () use ($actor, $id, $change) {
            $task = Task::visible($actor)->lockForUpdate()->findOrFail($id);
            $change($task);
            $task->save();

            return $task->load('assignee:id,name', 'project:id,name');
        }, 3);
    }

    private function active(Task $task): void
    {
        abort_unless(in_array($task->status, Task::ACTIVE, true), 409, 'This task is locked.');
        // The scheduled Django job owns the overdue transition, including after a restart.
        abort_if($task->due_date->lt(today('UTC')), 409, 'Deadline passed. Waiting for the overdue check.');
    }

    private function assertDate(array $data): void
    {
        abort_if($data['due_date'] < today('UTC')->toDateString(), 409, 'Choose today or a later date.');
    }

    public function edit(User $actor, int $id, array $data): Task
    {
        abort_unless($actor->isAdmin(), 403);

        return $this->mutate($actor, $id, function (Task $task) use ($data) {
            $this->active($task);
            $this->assertDate($data);
            $task->fill($data);
        });
    }

    public function transition(User $actor, int $id, string $status, ?string $expected): Task
    {
        return $this->mutate($actor, $id, function (Task $task) use ($actor, $status, $expected) {
            abort_unless($actor->id === $task->assigned_user_id, 403);
            $this->active($task);
            abort_if($expected !== null && $task->status !== $expected, 409, 'Task changed. Refresh and retry.');
            abort_unless(in_array($status, ['TODO', 'IN_PROGRESS', 'DONE'], true), 422);
            $task->status = $status;
        });
    }

    public function close(User $actor, int $id): Task
    {
        abort_unless($actor->isAdmin(), 403);

        return $this->mutate($actor, $id, function (Task $task) {
            abort_unless($task->status === 'OVERDUE',409,'Only overdue tasks can be closed.');
            $task->status = 'CLOSED';
        });
    }
}
