<?php

namespace App\Http\Controllers;

use App\Actions\Roles\SaveRole;
use App\Http\Requests\RoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class RoleController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Role::class);

        return RoleResource::collection(Role::with('permissions')->orderBy('name')->get());
    }

    public function store(RoleRequest $request, SaveRole $save): JsonResponse
    {
        $role = $save(null, $request->validated('name'), $request->validated('permissions'));

        return (new RoleResource($role))->response()->setStatusCode(201);
    }

    public function show(Role $role): RoleResource
    {
        Gate::authorize('view', $role);

        return new RoleResource($role->load('permissions'));
    }

    public function update(RoleRequest $request, Role $role, SaveRole $save): RoleResource
    {
        return new RoleResource($save($role, $request->validated('name'), $request->validated('permissions')));
    }

    public function destroy(Role $role): Response
    {
        Gate::authorize('delete', $role);
        DB::transaction(function () use ($role): void {
            $role = Role::query()->lockForUpdate()->findOrFail($role->id);
            abort_if($role->isSystem(), 403);
            abort_if($role->users()->exists(), 409, 'Reassign users before deleting this role.');
            $role->permissions()->detach();
            $role->delete();
        });

        return response()->noContent();
    }
}
