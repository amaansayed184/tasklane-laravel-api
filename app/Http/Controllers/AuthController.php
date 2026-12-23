<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:10|max:72',
            'role' => 'missing',
        ]);
        $user = User::create($data)->refresh();

        return $this->issue($user, 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|email|max:255', 'password' => 'required|string|max:72']);
        $user = User::where('email', $data['email'])->first();
        abort_unless($user && Hash::check($data['password'], $user->password), 401);

        return $this->issue($user, 200);
    }

    private function issue(User $user, int $status)
    {
        return $this->ok([
            'user' => $user, 'token' => $user->createToken('tasklane')->plainTextToken,
        ], $status)->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return $this->ok(null);
    }

    public function me(Request $request)
    {
        return $this->ok($request->user());
    }

    public function users()
    {
        return $this->ok(User::where('role', 'USER')->orderBy('name')->get(['id', 'name', 'email']));
    }
}
