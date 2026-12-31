<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class AddressController extends Controller
{
    public function index(Request $request) { return $request->user()->addresses()->orderByDesc('id')->paginate(30); }
    public function store(Request $request)
    {
        $data=$this->data($request);
        return DB::transaction(function () use ($request,$data) {
            $owner=User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_if($owner->addresses()->count()>=30,422,'Address limit reached.');
            return response()->json($owner->addresses()->create($data),201);
        },3);
    }
    public function update(Request $request,int $address)
    {
        $row=$request->user()->addresses()->findOrFail($address);$row->update($this->data($request));return $row;
    }
    public function destroy(Request $request,int $address)
    {
        $request->user()->addresses()->findOrFail($address)->delete();return response()->noContent();
    }
    private function data(Request $request): array
    {
        return $request->validate(['line1'=>['required','string','max:120'],'line2'=>['nullable','string','max:120'],
            'city'=>['required','string','max:80'],'region'=>['required','string','max:80'],
            'postal_code'=>['required','regex:/^\d{5}(?:-\d{4})?$/D'],'country'=>['required','in:US']]);
    }
}
