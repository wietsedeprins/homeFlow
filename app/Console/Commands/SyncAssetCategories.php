<?php

namespace App\Console\Commands;

use App\Domain\Assets\AssetCategorySync;
use Illuminate\Console\Command;

class SyncAssetCategories extends Command
{
    protected $signature = 'assets:sync-categories';

    protected $description = 'Synchroniseer de installatiecategorieën met config/asset_categories.php';

    public function handle(AssetCategorySync $sync): int
    {
        $result = $sync->sync();

        $this->info("{$result['categories']} categorieën en {$result['fields']} velden gesynchroniseerd.");

        return self::SUCCESS;
    }
}
