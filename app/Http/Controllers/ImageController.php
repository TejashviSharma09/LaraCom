<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImageCreateRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageController extends Controller
{
    public function upload(ImageCreateRequest $request) {
        \Gate::authorize("edit", "orders");

        $file = $request->file("image");
        $name = Str::random(10);
        $url = Storage::putFileAs("images", $file, $name . "." . $file->extension()); 

        return [
            "url" => env("APP_URL")."/".$url
        ];
    }
}
