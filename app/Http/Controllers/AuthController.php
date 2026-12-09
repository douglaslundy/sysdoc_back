<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\ValidCpf;
use App\Services\AuditService;
use App\Services\SystemAlertService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function unauthorized()
    {
        return response()->json(['error' => 'Não autorizado'], 401);
    }

    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email',
            'cpf' => ['required', 'digits:11', 'unique:users,cpf', new ValidCpf()],
            'password' => 'required|string|min:8',
            'password_confirm' => 'required|same:password',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'cpf' => $request->cpf,
            'password' => Hash::make($request->password),
        ]);

        $token = $this->issueSingleSessionToken($user);

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'cpf' => 'required|string',
            'password' => 'required',
        ]);

        $user = User::where('cpf', $request->cpf)->where('active', true)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Usuário ou senha inválidos.'], 401);
        }

        $token = $this->issueSingleSessionToken($user);

        AuditService::record('LOGIN', null, null, null, $user);
        app(SystemAlertService::class)->dispatch('acesso', 'usuario_login', [
            'alvo_usuario' => $user, 'actor' => $user, 'ip' => $request->ip(),
        ]);

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function validateToken()
    {
        $user = auth()->user();

        return response()->json([
            'message' => 'Authenticated',
            'user' => $this->userPayload($user),
        ]);
    }

    public function logout()
    {
        auth()->user()->tokens()->delete();

        return response()->json(['message' => 'Logout efetuado com sucesso.']);
    }

    /** Heartbeat do front: so cliques/teclas reais chegam aqui, entao so eles renovam a inatividade. */
    public function activity(Request $request)
    {
        $request->user()->currentAccessToken()->forceFill(['last_activity_at' => now()])->saveQuietly();

        return response()->noContent();
    }

    /** Sessao unica: um novo login apaga os tokens anteriores (o outro dispositivo cai no proximo 401). */
    private function issueSingleSessionToken(User $user): string
    {
        $user->tokens()->delete();
        $created = $user->createToken('token');
        $created->accessToken->forceFill(['last_activity_at' => now()])->save();

        return $created->plainTextToken;
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'profile' => $user->profile,
        ];
    }
}
