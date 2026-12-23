<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    public const ACTIVE = ['TODO', 'IN_PROGRESS'];

    protected $fillable = ['title', 'description', 'priority', 'due_date', 'assigned_user_id'];

    protected function casts(): array
    {
        return ['due_date' => 'date:Y-m-d'];
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function scopeVisible(Builder $query, User $user): void
    {
        if (! $user->isAdmin()) {
            $query->where('assigned_user_id', $user->id);
        }
    }
}
