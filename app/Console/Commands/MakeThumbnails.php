<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\ProductThumbnail;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bandaros:make-thumbnails')]
#[Description('Make list thumbnails for product photos that don\'t have one yet')]
class MakeThumbnails extends Command
{
    public function handle(ProductThumbnail $thumbnails): int
    {
        $made = 0;
        $skipped = 0;

        // Every shop's products, including those in the trash.
        Product::withoutGlobalScope('team')
            ->withTrashed()
            ->whereNotNull('image_path')
            ->whereNull('thumbnail_path')
            ->chunkById(100, function ($products) use ($thumbnails, &$made, &$skipped) {
                foreach ($products as $product) {
                    $path = $thumbnails->make($product->image_path);

                    if ($path === null) {
                        $skipped++;

                        continue;
                    }

                    // Not a change anyone made: no audit entry, and "last updated" stays as it was.
                    $product->timestamps = false;
                    $product->forceFill(['thumbnail_path' => $path])->saveQuietly();
                    $made++;
                }
            });

        $this->info("Made {$made} thumbnail(s), skipped {$skipped}.");

        return self::SUCCESS;
    }
}
