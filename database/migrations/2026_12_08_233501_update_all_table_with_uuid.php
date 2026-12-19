<?php
// database/migrations/xxxx_add_sync_columns_to_tables.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $tables = [
            'companies', 'numberings', 'categories', 'details',
            'providers', 'expenses', 'products', 'mouvements',
            'clients', 'sales', 'sale_details', 'devis', 'devis_details',
        ];

        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->uuid('sync_id')->nullable()->unique();
                $t->timestamp('synced_at')->nullable();
                $t->softDeletes(); // important pour la suppression offline
            });
        }
    }

    public function down(): void
    {
        // ...
    }
};