<?php

use App\Domain\Assets\AssetCategorySync;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Load the platform categories from config/asset_categories.php in every environment.
     * The sync is idempotent; after a change to the config run `php artisan assets:sync-categories`.
     */
    public function up(): void
    {
        app(AssetCategorySync::class)->sync();
    }

    public function down(): void
    {
        // Categories stay: assets may refer to them. The tables are dropped by the earlier migration.
    }
};
