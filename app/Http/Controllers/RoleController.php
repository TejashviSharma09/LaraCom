<?php

namespace App\Http\Controllers;

use App\Http\Resources\RoleResource;
use App\Models\Role;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        \Gate::authorize("view", "roles");
        return RoleResource::collection(Role::all());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        \Gate::authorize("edit", "roles");
        $request->validate(['name' => ['required', 'string', 'max:255', 'unique:roles,name']]);
        abort_if(in_array(strtolower(trim($request->input('name'))), ['admin', 'customer'], true), 422);
        $role = Role::create($request->only("name"));

        if( $permission_ids = $request->input("permissions") ) {
            foreach( $permission_ids as $permission_id ) {
                \DB::table("role_permission")->insert([
                    "role_id" => $role->id,
                    "permission_id" => $permission_id,
                ]);
            }
        }

        return response()->json(["role" => new RoleResource($role)], Response::HTTP_CREATED);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        \Gate::authorize("view", "roles");
        $role = Role::find($id); 

        if( !$role ) return response()->json(["message" => "Role not found for id: $id"], Response::HTTP_NOT_FOUND);

        return response()->json(new RoleResource($role), Response::HTTP_ACCEPTED);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        \Gate::authorize("edit", "roles");
        $role = Role::find($id);

        if( !$role ) return response()->json(["message" => "Role not found for id: $id"], Response::HTTP_NOT_FOUND);

        abort_if(in_array(strtolower($role->name), ['admin', 'customer'], true), 403);
        $request->validate(['name' => ['required', 'string', 'max:255', \Illuminate\Validation\Rule::unique('roles', 'name')->ignore($role)]]);
        abort_if(in_array(strtolower(trim($request->input('name'))), ['admin', 'customer'], true), 422);
        $role->update($request->only("name"));
        
        \DB::table("role_permission")->where("role_id", $role->id)->delete();

        if( $permission_ids = $request->input("permissions") ) {
            foreach( $permission_ids as $permission_id ) {
                \DB::table("role_permission")->insert([
                    "role_id" => $role->id,
                    "permission_id" => $permission_id,
                ]);
            }
        }

        return response()->json(new RoleResource($role), Response::HTTP_ACCEPTED);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        \Gate::authorize("edit", "roles");
        $role = Role::find($id);

        if( !$role ) return response()->json(["message" => "Role not found for id: $id"], Response::HTTP_NOT_FOUND);

        abort_if(in_array(strtolower($role->name), ['admin', 'customer'], true), 403);
        \DB::table("role_permission")->where("role_id", $role->id)->delete();
        $role->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
