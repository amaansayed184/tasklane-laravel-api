<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('email')->unique();
            $t->string('password');
            $t->enum('role', ['USER', 'ADMIN'])->default('USER');
            $t->timestamps();
        });
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->text('description');
            $t->timestamps();
        });
        Schema::create('tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('assigned_user_id')->constrained('users')->restrictOnDelete();
            $t->string('title', 160);
            $t->text('description');
            $t->enum('status', ['TODO', 'IN_PROGRESS', 'DONE', 'OVERDUE', 'CLOSED'])->default('TODO');
            $t->enum('priority', ['LOW', 'MEDIUM', 'HIGH']);
            $t->date('due_date');
            $t->timestamps();
            $t->index(['status', 'due_date']);
            $t->index(['assigned_user_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('users');
    }
};
