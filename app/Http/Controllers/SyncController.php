<?php

namespace App\Http\Controllers;

use App\Models\Stock\Category;
use App\Models\Client;
use App\Models\Company;
use App\Models\Stock\Detail;
use App\Models\Devis;
use App\Models\Devis_details;
use App\Models\Expense;
use App\Models\Stock\Mouvement;
use App\Models\Numbering;
use App\Models\Stock\Product;
use App\Models\Stock\Provider;
use App\Models\Sales;
use App\Models\SaleDetail;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Native\Desktop\Dialog;
use Throwable;

class SyncController extends Controller
{
    /**
     * Ordre strict des tables selon les dépendances de clés étrangères.
     */
    private const TABLES_ORDER = [
        'companies',
        'users',
        'numberings',
        'categories',
        'details',
        'providers',
        'clients',
        'products',
        'mouvements',
        'expenses',
        'devis',
        'sales',
        'devis_details',
        'sale_details',
    ];

    /**
     * Correspondance table => classe du modèle Eloquent.
     * Adaptez les noms de classes si vos modèles portent un autre nom.
     */
    private const TABLE_MODELS = [
        'companies'     => Company::class,
        'users'         => User::class,
        'numberings'    => Numbering::class,
        'categories'    => Category::class,
        'details'       => Detail::class,
        'providers'     => Provider::class,
        'clients'       => Client::class,
        'products'      => Product::class,
        'mouvements'    => Mouvement::class,
        'expenses'      => Expense::class,
        'devis'         => Devis::class,
        'sales'         => Sales::class,
        'devis_details' => Devis_details::class,
        'sale_details'  => SaleDetail::class,
    ];

    /**
     * Correspondance : colonne_fk_locale => [table_parente, colonne_sync_id_dans_payload]
     */
    private const FK_MAPPINGS = [
        'company_id'   => ['table' => 'companies',  'sync_key' => 'company_sync_id'],
        'user_id'      => ['table' => 'users',      'sync_key' => 'user_sync_id'],
        'numbering_id' => ['table' => 'numberings', 'sync_key' => 'numbering_sync_id'],
        'category_id'  => ['table' => 'categories', 'sync_key' => 'category_sync_id'],
        'detail_id'    => ['table' => 'details',    'sync_key' => 'detail_sync_id'],
        'provider_id'  => ['table' => 'providers',  'sync_key' => 'provider_sync_id'],
        'client_id'    => ['table' => 'clients',    'sync_key' => 'client_sync_id'],
        'product_id'   => ['table' => 'products',   'sync_key' => 'product_sync_id'],
        'mouvement_id' => ['table' => 'mouvements', 'sync_key' => 'mouvement_sync_id'],
        'expense_id'   => ['table' => 'expenses',   'sync_key' => 'expense_sync_id'],
        'devis_id'     => ['table' => 'devis',      'sync_key' => 'devis_sync_id'],
        'sale_id'      => ['table' => 'sales',      'sync_key' => 'sale_sync_id'],
    ];

    //index
    public function sync(){
        return view('sync.sync');
    }
    /**
     * Exporte les données vers un fichier JSON.
     * Utilise scopeUnsynced() lorsque only_unsynced=1 (ou par défaut si souhaité).
     */
    public function export(Request $request)
    {
        $onlyUnsynced = $request->boolean('only_unsynced', false);
        $markAsSynced = $request->boolean('mark_as_synced', false);

        $data = [];
        $syncedModels = [];

        foreach (self::TABLES_ORDER as $table) {
            if (!Schema::hasTable($table)) {
                $data[$table] = [];
                continue;
            }

            $modelClass = self::TABLE_MODELS[$table] ?? null;
            $usesHasSyncId = $modelClass
                && class_exists($modelClass)
                && in_array('App\Models\Concerns\HasSyncId', class_uses_recursive($modelClass), true);

            if ($usesHasSyncId) {
                /** @var Model $modelClass */
                $query = $onlyUnsynced
                    ? $modelClass::query()->unsynced()
                    : $modelClass::query();

                $models = $query->get();
                $data[$table] = [];

                foreach ($models as $model) {
                    $item = $model->getAttributes();

                    if (empty($item['sync_id'])) {
                        $item['sync_id'] = (string) Str::uuid();
                    }

                    $this->attachParentSyncIds($item);
                    $data[$table][] = $item;

                    if ($markAsSynced) {
                        $syncedModels[] = $model;
                    }
                }
            } else {
                // Repli propre si un modèle n'utilise pas encore HasSyncId
                $query = DB::table($table);

                if ($onlyUnsynced && Schema::hasColumn($table, 'synced_at')) {
                    $query->where(function ($q) use ($table) {
                        $q->whereNull('synced_at');
                        if (Schema::hasColumn($table, 'updated_at')) {
                            $q->orWhereColumn('updated_at', '>', 'synced_at');
                        }
                    });
                }

                $rows = $query->get();
                $data[$table] = [];

                foreach ($rows as $row) {
                    $item = (array) $row;

                    if (empty($item['sync_id'])) {
                        $item['sync_id'] = (string) Str::uuid();
                    }

                    $this->attachParentSyncIds($item);
                    $data[$table][] = $item;
                }
            }
        }

        if ($markAsSynced) {
            foreach ($syncedModels as $model) {
                if (method_exists($model, 'markAsSynced')) {
                    $model->markAsSynced();
                }
            }
        }

        $payload = [
            'meta' => [
                'format_version'  => 1,
                'exported_at'     => now()->toIso8601String(),
                'source_instance' => config('app.name', 'nativephp-desktop'),
                'checksum'        => hash('sha256', json_encode($data)),
            ],
            'data' => $data,
        ];

        $fileName = 'sync-export-' . now()->format('Y-m-d-His') . '.json';

        return response()->streamDownload(function () use ($payload) {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $fileName, [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Ajoute les *_sync_id des enregistrements parents dans un tableau d'attributs.
     */
    private function attachParentSyncIds(array &$item): void
    {
        foreach (self::FK_MAPPINGS as $fkCol => $mapping) {
            if (array_key_exists($fkCol, $item) && !empty($item[$fkCol])) {
                $parentSyncId = DB::table($mapping['table'])
                    ->where('id', $item[$fkCol])
                    ->value('sync_id');

                if ($parentSyncId) {
                    $item[$mapping['sync_key']] = $parentSyncId;
                }
            }
        }
    }

    /**
     * Importe un fichier JSON d'export dans la base locale.
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:json,txt'],
        ]);

        $rawContent = file_get_contents($request->file('file')->getRealPath());
        $payload = json_decode($rawContent, true);

        if (!is_array($payload) || !isset($payload['data']) || !is_array($payload['data'])) {
            return response()->json([
                'message' => 'Format de fichier de synchronisation invalide.',
            ], 422);
        }

        if (!empty($payload['meta']['checksum'])) {
            $expectedChecksum = hash('sha256', json_encode($payload['data']));
            if (!hash_equals($payload['meta']['checksum'], $expectedChecksum)) {
                return response()->json([
                    'message' => 'Le fichier est corrompu ou a été modifié (checksum invalide).',
                ], 422);
            }
        }

        $summary = [];
        $now = now();

        try {
            DB::transaction(function () use ($payload, &$summary, $now) {
                foreach (self::TABLES_ORDER as $table) {
                    if (!Schema::hasTable($table) || empty($payload['data'][$table])) {
                        $summary[$table] = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
                        continue;
                    }

                    $inserted = 0;
                    $updated = 0;
                    $skipped = 0;

                    $tableColumns = Schema::getColumnListing($table);

                    foreach ($payload['data'][$table] as $row) {
                        if (!is_array($row) || empty($row['sync_id'])) {
                            $skipped++;
                            continue;
                        }

                        $record = $row;

                        foreach (self::FK_MAPPINGS as $fkCol => $mapping) {
                            if (in_array($fkCol, $tableColumns, true)) {
                                $parentSyncId = $record[$mapping['sync_key']] ?? null;

                                if (!empty($parentSyncId)) {
                                    $localParentId = DB::table($mapping['table'])
                                        ->where('sync_id', $parentSyncId)
                                        ->value('id');

                                    $record[$fkCol] = $localParentId;
                                }
                            }
                        }

                        unset($record['id']);

                        foreach (self::FK_MAPPINGS as $mapping) {
                            unset($record[$mapping['sync_key']]);
                        }

                        $record = array_intersect_key($record, array_flip($tableColumns));

                        if (in_array('synced_at', $tableColumns, true)) {
                            $record['synced_at'] = $now;
                        }

                        $existing = DB::table($table)
                            ->where('sync_id', $record['sync_id'])
                            ->first();

                        if ($existing) {
                            if (
                                isset($record['updated_at'], $existing->updated_at) &&
                                $existing->updated_at > $record['updated_at']
                            ) {
                                $skipped++;
                                continue;
                            }

                            DB::table($table)
                                ->where('sync_id', $record['sync_id'])
                                ->update($record);
                            $updated++;
                        } else {
                            DB::table($table)->insert($record);
                            $inserted++;
                        }
                    }

                    $summary[$table] = [
                        'inserted' => $inserted,
                        'updated'  => $updated,
                        'skipped'  => $skipped,
                    ];
                }
            });

            return response()->json([
                'message' => 'Synchronisation importée avec succès.',
                'summary' => $summary,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Erreur lors de l\'import : ' . $e->getMessage(),
            ], 500);
        }
    }
}