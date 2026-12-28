<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Http\Resources\PermissionResource;
use App\Models\Permission;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class PermissionController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Permission::class);

        return PermissionResource::collection(Permission::whereIn('name', PermissionName::values())->orderBy('name')->get());
    }
}
