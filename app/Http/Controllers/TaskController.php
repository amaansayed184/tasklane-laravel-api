<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\User;
use App\Services\TaskService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function __construct(private TaskService $service) {}

    private function attributes(Request $r): array
    {
        return $r->validate([
            'title' => 'required|string|max:160',
            'description' => 'required|string|max:5000',
            'priority' => 'required|in:LOW,MEDIUM,HIGH',
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today('UTC')->toDateString()],
            'assigned_user_id' => ['required', 'integer', Rule::exists(User::class, 'id')->where('role', 'USER')],
            'status' => 'missing', 'project_id' => 'missing',
        ]);
    }

    public function index(Request $r)
    {
        $filters = $r->validate([
            'project_id' => 'sometimes|integer|min:1',
            'status' => 'sometimes|in:TODO,IN_PROGRESS,DONE,OVERDUE,CLOSED',
            'priority' => 'sometimes|in:LOW,MEDIUM,HIGH',
        ]);
        $tasks = Task::visible($r->user())->where($filters)
            ->with('assignee:id,name', 'project:id,name')->orderBy('due_date')->orderBy('id')->get();

        return $this->ok($tasks);
    }

    public function show(Request $r, int $id)
    {
        return $this->ok(Task::visible($r->user())->with('assignee:id,name', 'project:id,name')->findOrFail($id));
    }

    public function store(Request $r, int $id)
    {
        $task = $this->service->create($id, $this->attributes($r));

        return $this->ok($task->load('assignee:id,name', 'project:id,name'), 201);
    }

    public function update(Request $r, int $id)
    {
        return $this->ok($this->service->edit($r->user(), $id, $this->attributes($r)));
    }

    public function status(Request $r, int $id)
    {
        $data = $r->validate([
            'status' => 'required|in:TODO,IN_PROGRESS,DONE',
            'expected_status' => 'sometimes|in:TODO,IN_PROGRESS',
            'assigned_user_id' => 'missing', 'due_date' => 'missing', 'title' => 'missing',
            'priority' => 'missing', 'description' => 'missing', 'project_id' => 'missing',
        ]);

        return $this->ok($this->service->transition($r->user(), $id, $data['status'], $data['expected_status'] ?? null));
    }

    public function close(Request $r, int $id)
    {
        return $this->ok($this->service->close($r->user(),$id));
    }
}
