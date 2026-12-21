<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Console\Commands;

use App\Modules\Catalog\Application\ProductImageService;
use Illuminate\Console\Command;

/**
 * Removes upload files under `storage/app/public/products` that no `cat_product_media` row
 * references any more — abandoned uploads, rolled-back saves or files left after a crash.
 * Only files older than `--hours` are touched, so an in-flight upload is never deleted.
 */
final class PruneOrphanMediaCommand extends Command
{
    protected $signature = 'catalog:prune-orphan-media
        {--hours=24 : Only delete files older than this many hours}
        {--dry-run : Report what would be deleted without deleting}';

    protected $description = 'Delete orphaned product image files under storage/app/public/products.';

    public function handle(ProductImageService $images): int
    {
        $hours = max(0, (int) $this->option('hours'));
        $dryRun = (bool) $this->option('dry-run');

        $deleted = $images->pruneOrphans($hours * 60, $dryRun);

        $this->info($dryRun
            ? "{$deleted} orphan file(s) would be deleted."
            : "{$deleted} orphan file(s) deleted.");

        return self::SUCCESS;
    }
}
