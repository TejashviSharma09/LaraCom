<?php
namespace App\Jobs;

use App\Models\ProductMedia;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class RemoveDetachedProductMedia implements ShouldQueue
{
    use Queueable;
    public function __construct(public string $path) {}
    public function handle(): void
    {
        // Only freshly generated, dedicated product media keys. Legacy image URLs cannot use this namespace.
        if (preg_match('~^products/media/[A-Za-z0-9]+\.(?:jpg|jpeg|png|webp)$~D', $this->path)
            && ! ProductMedia::query()->where('path', $this->path)->exists()
            && ! \App\Models\Product::query()->where('image','like','%/storage/'.$this->path.'%')->exists()) {
            Storage::disk('public')->delete($this->path);
        }
    }
}
