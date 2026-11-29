<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductCreateRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ProductController extends Controller
{
    public function index() {
        // \Gate::authorize("view", "products");    // comment to allow public access 
        return ProductResource::collection(Product::paginate());
    }

    public function show($id) {
        // \Gate::authorize("view", "products");    // comment to allow public access 

        $product = Product::find($id); 
        if( !$product ) return response()->json("No product found with id: $id", Response::HTTP_NOT_FOUND);
        
        return response()->json(new ProductResource($product));
    }

    public function store(ProductCreateRequest $request) {
        \Gate::authorize("edit", "products"); 

        // $file = $request->file("image");
        // $name = Str::random(10);
        // $url = Storage::putFileAs("images", $file, $name . "." . $file->extension()); 

        // $product = Product::create([
        //     "title" => $request->input("title"),
        //     "description" => $request->input("description"),
        //     "image" => env("APP_URL")."/".$url,
        //     "price" => $request->input("price"),
        // ]);

        $product = Product::create(
            $request->only("title","description", "image", "price")
        );

        return response()->json(new ProductResource($product), Response::HTTP_CREATED);
    } 

    public function update(Request $request, $id) {
        \Gate::authorize("edit", "products");
        $product = Product::find($id);
        $product->update(
            $request->only("title","description", "image", "price")
        );

        return response()->json(new ProductResource($product), Response::HTTP_ACCEPTED);
    } 

    public function destroy($id) {
        \Gate::authorize("edit", "products");
        Product::destroy($id);

        return response()->json(null, Response::HTTP_NO_CONTENT); 
    }
}
