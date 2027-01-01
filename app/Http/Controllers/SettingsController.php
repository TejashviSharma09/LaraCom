<?php
namespace App\Http\Controllers;
use App\Contracts\StoreSettings;
use App\Services\CatalogCache;
use Illuminate\Http\Request;
final class SettingsController extends Controller {
    public function publicOptions(StoreSettings $settings) {
        return response()->json(['data'=>app(CatalogCache::class)->remember('public-settings',[],fn()=>$settings->getMany(true))]);
    }
    public function index(Request $request,StoreSettings $settings) {
        abort_unless($request->user()->isAdministrator(),403);return response()->json(['data'=>$settings->getMany()]);
    }
    public function update(Request $request,string $key,StoreSettings $settings) {
        abort_unless($request->user()->isAdministrator(),403);
        $data=$request->validate(['value'=>'present','version'=>'required|integer|min:0']);
        return response()->json(['data'=>$settings->set($key,$data['value'],(int)$data['version'],$request->user()->id),'message'=>__('commerce.saved'),'code'=>'setting_updated']);
    }
    public function locale(Request $request) {
        $data=$request->validate(['locale'=>'required|in:en,hi,fr']);
        $request->user()->forceFill(['locale'=>$data['locale']])->save();
        return response()->json(['data'=>['locale'=>$data['locale']]]);
    }
}
