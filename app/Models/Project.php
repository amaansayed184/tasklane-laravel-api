<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    protected $fillable = ['name', 'description'];

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function scopeVisible(Builder $query, User $user): void
    {
        if (! $user->isAdmin()) {
            $query->whereHas('tasks', fn ($tasks) => $tasks->visible($user));
        }
    }
}
