<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateInfoRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
// use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use App\Http\Requests\UserCreateRequest;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index() {
        \Gate::authorize("view", "users");
        
        // return User::all();
        // return User::paginate(10);
        // return User::with("role")->paginate();

        $user = User::paginate(10);
        return UserResource::collection($user);
    }

    public function show($id) {
        \Gate::authorize("view", "users");

        // return User::findOrFail($id);
        $user = User::find($id); 
        if( !$user ) return response()->json(["message" => "User not found"], RESPONSE::HTTP_NOT_FOUND);

        return new UserResource($user);
    }

    public function store(UserCreateRequest $request) {
        \Gate::authorize("edit", "users");

        // $request->validate([
        //     "first_name" => "required|string|max:255",
        //     "last_name" => "required|string|max:255",
        //     "email" => "required|email|unique:users,email",
        //     "password" => "required|string|min:8",
        // ]);
        // $user = User::create($request->all());

        $user = User::create([
            "first_name" => $request->input("first_name"),
            "last_name" => $request->input("last_name"),
            "email" => $request->input("email"),
            "password" => $request->input("password") ? bcrypt($request->input("password")) : Hash::make("password"),
            // "password" => Hash::make("password"),
            "role_id" => $request->input("role_id")
        ]);


        // return response()->json(["message" => "User created successfully", "user" => $user], 201);
        return response()->json(["user" => new UserResource($user)], Response::HTTP_CREATED);
    }

    public function update(UserUpdateRequest $request, $id) {
        \Gate::authorize("edit", "users");

        $user = User::find($id); 
        if( !$user ) return response()->json(["message" => "User not found"], RESPONSE::HTTP_NOT_FOUND);

        // $request->validate([
        //     "first_name" => "sometimes|required|string|max:255",
        //     "last_name" => "sometimes|required|string|max:255",
        //     // "email" => "sometimes|required|email|unique:users,email,$id",
        //     "email" => [
        //         "sometimes",
        //         "required",
        //         "email",
        //         Rule::unique("users", "email")->ignore($id),
        //     ],
        // ]);
        // $user->update($request->all());
        
        // $user->update([
        //     "first_name" => $request->input("first_name"),
        //     "last_name" => $request->input("last_name"),
        //     "email" => $request->input("email")
        // ]);
        $user->update( $request->only( ["first_name", "last_name", "email", "role_id"] ) );


        // return response()->json(["message" => "User updated successfully", "user" => $user], 202);
        return response()->json(["user" => new UserResource($user)], Response::HTTP_ACCEPTED);
    }

    public function destroy($id) {
        \Gate::authorize("edit", "users");

        // User::destroy($id);
        // return response()->json(null,Response::HTTP_NO_CONTENT);

        $user = User::find($id); 
        if( !$user ) return response()->json(["message" => "User not found"], Response::HTTP_NOT_FOUND);

        $user->delete();

        // return response()->json(["message" => "User deleted successfully"], 204);
        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    public function userProfile() {
        // return Auth::user();
        $user = Auth::user(); 
        
        return (new UserResource($user))->additional([
            "data" => [
                "permissions" => $user->permissions(),
            ]
        ]);
    }

    public function updateInfo(UpdateInfoRequest $request) {
        $user = Auth::user(); 

        $user->update(
            $request->only("first_name", "last_name", "email")
        );

        return response()->json(new UserResource($user), Response::HTTP_ACCEPTED);
    }

    public function updatePassword(UpdatePasswordRequest $request) {
        $user = Auth::user(); 

        $user->update([
            "password" => $request->input("password") ? bcrypt($request->input("password")) : Hash::make("password")
        ]);

        return response()->json(new UserResource($user), Response::HTTP_ACCEPTED);
    }
}
