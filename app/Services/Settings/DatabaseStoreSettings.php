<?php
namespace App\Services\Settings;
use App\Contracts\StoreSettings;
use App\Domain\CatalogInvalidation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class DatabaseStoreSettings implements StoreSettings {
    public function get(string $key): mixed {
        abort_unless(isset(SettingDefinitions::ITEMS[$key]),404);
        $row=DB::table('store_settings')->where('key',$key)->first();
        return $row?json_decode($row->value,true,512,JSON_THROW_ON_ERROR):SettingDefinitions::ITEMS[$key]['default'];
    }
    public function getMany(bool $publicOnly=false): array {
        $definitions=array_filter(SettingDefinitions::ITEMS,fn($def)=>!$publicOnly||$def['public']);
        $rows=DB::table('store_settings')->whereIn('key',array_keys($definitions))->get()->keyBy('key');
        $out=[];foreach($definitions as $key=>$def) {
            $row=$rows->get($key);$out[$key]=['value'=>$row?json_decode($row->value,true,512,JSON_THROW_ON_ERROR):$def['default'],'version'=>(int)($row->version??0),'type'=>$def['type']];
        }
        return $out;
    }
    public function set(string $key,mixed $value,int $version,int $actorId): array {
        abort_unless(isset(SettingDefinitions::ITEMS[$key]),404);
        if (!SettingDefinitions::valid($key,$value)) { throw ValidationException::withMessages(['value'=>__('commerce.invalid_setting')]); }
        return DB::transaction(function() use($key,$value,$version,$actorId) {
            $actor=User::query()->lockForUpdate()->findOrFail($actorId);
            abort_unless($actor->hasVerifiedEmail() && $actor->isAdministrator(),403);
            $row=DB::table('store_settings')->where('key',$key)->lockForUpdate()->first();
            abort_unless($row && (int)$row->version===$version,409,'Setting version conflict.');
            $encoded=json_encode($value,JSON_THROW_ON_ERROR);$next=$version+1;
            DB::table('store_setting_audits')->insert(['key'=>$key,'version'=>$next,'previous'=>$row->value,'value'=>$encoded,'actor_id'=>$actorId,'created_at'=>now()]);
            DB::table('store_settings')->where('key',$key)->update(['value'=>$encoded,'version'=>$next,'updated_by'=>$actorId,'updated_at'=>now()]);
            if (SettingDefinitions::ITEMS[$key]['public']) { app(CatalogInvalidation::class)->afterCommit(); }
            return ['value'=>$value,'version'=>$next,'type'=>SettingDefinitions::ITEMS[$key]['type']];
        },3);
    }
}
