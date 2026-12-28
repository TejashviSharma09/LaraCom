<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImageCreateRequest;
use Illuminate\Http\JsonResponse;

class ImageController extends Controller
{
    public function upload(ImageCreateRequest $request): JsonResponse
    {
        $path = $request->file('image')->store('products', 'public');
        abort_if($path === false, 503, 'Unable to store image.');

        return response()->json(['url' => '/storage/'.$path], 201);
    }
}
