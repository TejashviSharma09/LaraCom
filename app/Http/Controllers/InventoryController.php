<?php
namespace App\Http\Controllers;

use App\Actions\Inventory\AdjustInventory;
use App\Enums\PermissionName;
use App\Models\ProductVariant;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function show(Request $request, ProductVariant $variant)
    {
        abort_unless($request->user()->hasAccess(PermissionName::AdjustInventory),403);
        $inventory=$variant->inventory;
        return response()->json(['data'=>$inventory ? ['on_hand'=>$inventory->on_hand,'reserved'=>$inventory->reserved,
            'available'=>$inventory->available(),'movements'=>$inventory->movements()->latest('id')->paginate(30)] : null]);
    }
    public function adjust(Request $request, ProductVariant $variant, AdjustInventory $adjust)
    {
        abort_unless($request->user()->hasAccess(PermissionName::AdjustInventory),403);
        $data=$request->validate(['operation_key'=>['required','uuid'],'delta'=>['required','integer','between:-1000000000,1000000000'],
            'reason'=>['required','in:opening,receipt,correction'],'note'=>['nullable','string','max:255']]);
        return response()->json(['data'=>$adjust($request->user(),$variant,$data['operation_key'],(int)$data['delta'],$data['reason'],$data['note']??null)]);
    }
}
