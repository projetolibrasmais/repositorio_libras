<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Repositories\Eloquent\UserRepository;
use App\Support\AdministrativeAccess;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class UserController extends Controller implements HasMiddleware
{
    /**
     * Construct a new controller instance.
     */
    protected $userRepository;

    /**
     * Create a new controller instance.
     */
    public function __construct(UserRepository $userRepository)
    {
        $this->userRepository = $userRepository;
    }

    /**
     * Middleware assignment.
     */
    public static function middleware()
    {
        return [
            new Middleware('permission:view_users', only: ['index', 'show']),
            new Middleware('permission:create_users', only: ['create', 'store']),
            new Middleware('permission:edit_users', only: ['edit', 'update', 'resendInvitation']),
            new Middleware('permission:delete_users', only: ['destroy']),
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $users = $this->userRepository->all($request, 15);

        // Get all roles for filter
        $roles = Role::orderBy('name')->get();

        return view('users.index', compact('users', 'roles'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $roles = AdministrativeAccess::roles(request()->user());

        return view('users.create', compact('roles'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserRequest $request)
    {
        AdministrativeAccess::authorizeAssignments($request->user(), $request->validated('roles'));
        $user = $this->userRepository->create($request->validated());

        return $this->sendInvitation($user);
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user)
    {
        return view('users.show', compact('user'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        AdministrativeAccess::authorizeUser(request()->user(), $user);
        if ($user->id === 1) {
            return redirect()->route('users.index')->with('error', 'O usuário super-administrador não pode ser editado!');
        }

        $roles = AdministrativeAccess::roles(request()->user());

        return view('users.edit', compact('user', 'roles'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserRequest $request, User $user)
    {
        AdministrativeAccess::authorizeUser($request->user(), $user);
        AdministrativeAccess::authorizeAssignments($request->user(), $request->validated('roles'));
        if ($user->id === 1) {
            return redirect()->route('users.index')->with('error', 'O usuário super-administrador não pode ser editado!');
        }

        $this->userRepository->update($user->id, $request->validated());

        return redirect()->route('users.show', $user)->with('success', 'Usuário atualizado com sucesso!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user)
    {
        AdministrativeAccess::authorizeUser(request()->user(), $user);
        if ($user->id === 1) {
            return redirect()->route('users.index')->with('error', 'O usuário super-administrador não pode ser deletado!');
        }
        $this->userRepository->delete($user->id);

        return redirect()->route('users.index')->with('success', 'Usuário deletado com sucesso!');
    }

    public function resendInvitation(User $user)
    {
        AdministrativeAccess::authorizeUser(request()->user(), $user);

        return $this->sendInvitation($user);
    }

    private function sendInvitation(User $user)
    {
        try {
            $user->notify(new UserInvitation);
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('users.show', $user)->with('error',
                'O usuário está cadastrado, mas o convite não foi enviado. Use Reenviar convite para tentar novamente.');
        }

        return redirect()->route('users.show', $user)->with('success', 'Convite enviado com sucesso.');
    }
}
