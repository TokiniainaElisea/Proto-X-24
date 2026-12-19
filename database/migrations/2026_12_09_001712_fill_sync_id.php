<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const TABLES = [
        'companies',
        'numberings',
        'categories',
        'details',
        'providers',
        'expenses',
        'users',
        'products',
        'mouvements',
        'clients',
        'sales',
        'devis',
        'sale_details',
        'devis_details',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'sync_id')) {
                continue;
            }

            DB::table($table)
                ->whereNull('sync_id')
                ->orWhere('sync_id', '')
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($table) {
                    foreach ($rows as $row) {
                        DB::table($table)
                            ->where('id', $row->id)
                            ->update([
                                'sync_id' => (string) Str::uuid(),
                            ]);
                    }
                });
        }
    }

    public function down(): void
    {
        // Optionnel : ne pas effacer les UUID déjà générés en production
    }
};