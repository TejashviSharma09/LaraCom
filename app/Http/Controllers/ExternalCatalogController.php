<?php
namespace App\Http\Controllers;
use App\Models\Product;
use Illuminate\Http\Request;
final class ExternalCatalogController extends Controller {
    public function index(Request $request) {
        $page=(int)($request->validate(['page'=>'sometimes|integer|between:1,1000'])['page']??1);
        $products=Product::query()->where('status','published')->orderBy('id')->paginate(50,['id','title','price'],'page',$page);
        return response()->json(['data'=>$products->getCollection()->map(fn($p)=>['id'=>$p->id,'title'=>$p->title,'price'=>$p->price,'currency'=>'USD']),
            'page'=>$products->currentPage(),'total'=>$products->total()])->header('Cache-Control','private, no-store');
    }
}
