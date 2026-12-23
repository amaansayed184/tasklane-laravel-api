<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

Artisan::command('tasklane:admin', function () {
    $input = [
        'name' => trim((string) $this->ask('Name')),
        'email' => trim((string) $this->ask('Email')),
        'password' => $this->secret('Password (12 to 72 characters)'),
        'password_confirmation' => $this->secret('Confirm password'),
    ];

    $check = Validator::make($input, [
        'name' => 'required|string|max:100',
        'email' => 'required|email|max:255|unique:users,email',
        'password' => 'required|string|min:12|max:72|confirmed',
    ]);
    if ($check->fails()) {
        foreach ($check->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }

    $admin = new User($check->validated());
    $admin->role = 'ADMIN';
    $admin->save();
    $this->info('Administrator created.');

    return 0;
})->purpose('Create a new administrator from a trusted interactive console');
