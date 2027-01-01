<?php
namespace App\Services\Operations;
use App\Rules\ProductImageReference;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
final class Csv {
    public static function cell(mixed $value): string {
        $s=(string)$value;
        return preg_match('/^[\s\x00-\x1f]*[=+\-@]|^[\t\r\n]/u',$s) ? "'".$s : $s;
    }
    public function stage(string $path): array {
        $file=fopen($path,'rb');
        if (!$file) { throw ValidationException::withMessages(['file'=>'Unreadable CSV.']); }
        try {
            $header=fgetcsv($file,0,',','"','');
            if ($header!==['title','description','image','price']) {
                throw ValidationException::withMessages(['file'=>'Expected title,description,image,price header.']);
            }
            $rows=[];$seen=[];$line=1;
            while (($cells=fgetcsv($file,0,',','"',''))!==false) {
                $line++;
                if ($line>1001) { throw ValidationException::withMessages(['file'=>'Maximum 1000 data rows.']); }
                $data=count($cells)===4 ? array_combine($header,$cells) : [];
                $valid=Validator::make($data,['title'=>'required|string|max:255','description'=>'required|string|max:10000',
                    'image'=>['required','string','max:255',new ProductImageReference],
                    'price'=>'required|numeric|decimal:0,2|gt:0|max:999999.99'])->passes();
                $key=hash('sha256',serialize($data));
                $error=!$valid?'invalid row':(isset($seen[$key])?'duplicate row in file':null);
                $seen[$key]=true;
                // Don't persist rejected input (including malformed UTF-8 or personal data).
                if ($valid && !mb_check_encoding($data,'UTF-8')) { $error='invalid encoding'; }
                $rows[]=['line'=>$line,'data'=>$error?[]:$data,'status'=>$error?'invalid':'pending','error'=>$error];
            }
            if (!$rows) { throw ValidationException::withMessages(['file'=>'No rows.']); }
            return $rows;
        } finally { fclose($file); }
    }
}
