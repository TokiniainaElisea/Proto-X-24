<?php

use Livewire\Component;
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

//use Throwable;

new class extends Component {
    public bool $onlyUnsynced = true;
    public bool $markAsSynced = false;

    /** @var array<string, array{inserted: int, updated: int, skipped: int}> */
    public array $summary = [];

    public ?string $lastFilePath = null;
    public ?string $statusMessage = null;
    public ?string $errorMessage = null;

    private const TABLES_ORDER = ['companies', 'users', 'providers', 'clients', 'categories', 'details',  'products',  'mouvements', 'expenses', 'devis', 'sales', 'devis_details', 'sale_details'];

    private const TABLE_MODELS = [
        'companies' => Company::class,
        'users' => User::class,
        'categories' => Category::class,
        'details' => Detail::class,
        'providers' => Provider::class,
        'clients' => Client::class,
        'products' => Product::class,
        'mouvements' => Mouvement::class,
        'expenses' => Expense::class,
        'devis' => Devis::class,
        'sales' => Sale::class,
        'devis_details' => Devis_details::class,
        'sale_details' => SaleDetail::class,
    ];

    private const FK_MAPPINGS = [
        'company_id' => ['table' => 'companies', 'sync_key' => 'company_sync_id'],
        'user_id' => ['table' => 'users', 'sync_key' => 'user_sync_id'],
        'category_id' => ['table' => 'categories', 'sync_key' => 'category_sync_id'],
        'detail_id' => ['table' => 'details', 'sync_key' => 'detail_sync_id'],
        'provider_id' => ['table' => 'providers', 'sync_key' => 'provider_sync_id'],
        'client_id' => ['table' => 'clients', 'sync_key' => 'client_sync_id'],
        'product_id' => ['table' => 'products', 'sync_key' => 'product_sync_id'],
        'mouvement_id' => ['table' => 'mouvements', 'sync_key' => 'mouvement_sync_id'],
        'expense_id' => ['table' => 'expenses', 'sync_key' => 'expense_sync_id'],
        'devis_id' => ['table' => 'devis', 'sync_key' => 'devis_sync_id'],
        'sale_id' => ['table' => 'sales', 'sync_key' => 'sale_sync_id'],
    ];

    public function exportData(): void
    {
        $this->resetFeedback();

        $defaultFileName = 'sync-export-' . now()->format('Y-m-d-His') . '.json';
        $savePath = Dialog::new()
            ->title('Exporter la synchronisation')
            ->button('Enregistrer')
            ->defaultPath($this->defaultSyncDirectory() . DIRECTORY_SEPARATOR . $defaultFileName)
            ->filter('Fichiers JSON', ['json'])
            ->save();

        if (empty($savePath)) {
            $this->statusMessage = 'Export annulé.';
            return;
        }

        if (!Str::endsWith(strtolower($savePath), '.json')) {
            $savePath .= '.json';
        }

        try {
            $data = [];
            $syncedModels = [];
            $exportedSummary = [];

            foreach (self::TABLES_ORDER as $table) {
                if (!Schema::hasTable($table)) {
                    $data[$table] = [];
                    $exportedSummary[$table] = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
                    continue;
                }

                $modelClass = self::TABLE_MODELS[$table] ?? null;
                $usesHasSyncId = $modelClass && class_exists($modelClass) && in_array('App\Models\Concerns\HasSyncId', class_uses_recursive($modelClass), true);

                if ($usesHasSyncId) {
                    /** @var Model $modelClass */
                    $models = ($this->onlyUnsynced ? $modelClass::query()->unsynced() : $modelClass::query())->get();
                    $data[$table] = [];

                    foreach ($models as $model) {
                        $item = $model->getAttributes();

                        if (empty($item['sync_id'])) {
                            $item['sync_id'] = (string) Str::uuid();
                        }

                        $this->attachParentSyncIds($item);
                        $data[$table][] = $item;

                        if ($this->markAsSynced) {
                            $syncedModels[] = $model;
                        }
                    }
                } else {
                    $query = DB::table($table);

                    if ($this->onlyUnsynced && Schema::hasColumn($table, 'synced_at')) {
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

                $exportedSummary[$table] = [
                    'inserted' => count($data[$table]),
                    'updated' => 0,
                    'skipped' => 0,
                ];
            }

            $payload = [
                'meta' => [
                    'format_version' => 1,
                    'exported_at' => now()->toIso8601String(),
                    'source_instance' => config('app.name', 'nativephp-desktop'),
                    'checksum' => hash('sha256', json_encode($data)),
                ],
                'data' => $data,
            ];

            $jsonContent = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

            if ($jsonContent === false || file_put_contents($savePath, $jsonContent) === false) {
                throw new \RuntimeException("Impossible d'écrire le fichier : {$savePath}");
            }

            if ($this->markAsSynced) {
                foreach ($syncedModels as $model) {
                    if (method_exists($model, 'markAsSynced')) {
                        $model->markAsSynced();
                    }
                }
            }

            $totalExported = array_sum(array_column($exportedSummary, 'inserted'));
            $this->summary = $exportedSummary;
            $this->lastFilePath = $savePath;
            $this->statusMessage = "Export réussi ({$totalExported} ligne(s)) vers {$savePath}.";

            $this->notify('Export terminé', 'Fichier enregistré : ' . basename($savePath));
        } catch (Throwable $e) {
            report($e);
            $this->errorMessage = $e->getMessage();
            $this->notify('Erreur d\'export', $e->getMessage());
        }
    }

    public function importData(): void
    {
        $this->resetFeedback();

        $filePath = Dialog::new()
            ->title('Sélectionner un fichier de synchronisation')
            ->button('Importer')
            ->defaultPath($this->defaultSyncDirectory())
            ->filter('Fichiers JSON', ['json'])
            ->open();

        if (empty($filePath) || is_array($filePath)) {
            $this->statusMessage = 'Import annulé.';
            return;
        }

        if (!is_file($filePath) || !is_readable($filePath)) {
            $this->errorMessage = 'Le fichier sélectionné est introuvable ou illisible.';
            $this->notify('Erreur d\'import', $this->errorMessage);
            return;
        }

        $rawContent = file_get_contents($filePath);
        $payload = json_decode($rawContent ?: '', true);

        if (!is_array($payload) || !isset($payload['data']) || !is_array($payload['data'])) {
            $this->errorMessage = 'Format de fichier de synchronisation invalide.';
            $this->notify('Erreur d\'import', $this->errorMessage);
            return;
        }

        if (!empty($payload['meta']['checksum'])) {
            $expectedChecksum = hash('sha256', json_encode($payload['data']));
            if (!hash_equals($payload['meta']['checksum'], $expectedChecksum)) {
                $this->errorMessage = 'Le fichier est corrompu ou a été modifié (checksum invalide).';
                $this->notify('Erreur d\'import', $this->errorMessage);
                return;
            }
        }

        $importSummary = [];
        $now = now();

        try {
            DB::transaction(function () use ($payload, &$importSummary, $now) {
                foreach (self::TABLES_ORDER as $table) {
                    if (!Schema::hasTable($table) || empty($payload['data'][$table])) {
                        $importSummary[$table] = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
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
                                    $localParentId = DB::table($mapping['table'])->where('sync_id', $parentSyncId)->value('id');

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

                        $existing = DB::table($table)->where('sync_id', $record['sync_id'])->first();

                        if ($existing) {
                            if (isset($record['updated_at'], $existing->updated_at) && $existing->updated_at > $record['updated_at']) {
                                $skipped++;
                                continue;
                            }

                            DB::table($table)->where('sync_id', $record['sync_id'])->update($record);
                            $updated++;
                        } else {
                            DB::table($table)->insert($record);
                            $inserted++;
                        }
                    }

                    $importSummary[$table] = [
                        'inserted' => $inserted,
                        'updated' => $updated,
                        'skipped' => $skipped,
                    ];
                }
            });

            $this->summary = $importSummary;
            $this->lastFilePath = $filePath;

            $totalInserted = array_sum(array_column($importSummary, 'inserted'));
            $totalUpdated = array_sum(array_column($importSummary, 'updated'));

            $this->statusMessage = "Import réussi : {$totalInserted} ajoutée(s), {$totalUpdated} mise(s) à jour.";
            $this->notify('Import terminé', "{$totalInserted} ajoutée(s), {$totalUpdated} mise(s) à jour.");
        } catch (Throwable $e) {
            report($e);
            $this->errorMessage = 'Erreur lors de l\'import : ' . $e->getMessage();
            $this->notify('Erreur d\'import', $this->errorMessage);
        }
    }

    private function attachParentSyncIds(array &$item): void
    {
        foreach (self::FK_MAPPINGS as $fkCol => $mapping) {
            if (array_key_exists($fkCol, $item) && !empty($item[$fkCol])) {
                $parentSyncId = DB::table($mapping['table'])->where('id', $item[$fkCol])->value('sync_id');

                if ($parentSyncId) {
                    $item[$mapping['sync_key']] = $parentSyncId;
                }
            }
        }
    }

    private function defaultSyncDirectory(): string
    {
        $home = $_SERVER['HOME'] ?? ($_SERVER['USERPROFILE'] ?? null);
        if ($home && is_dir($home . DIRECTORY_SEPARATOR . 'Downloads')) {
            return $home . DIRECTORY_SEPARATOR . 'Downloads';
        }

        return storage_path('app');
    }

    private function notify(string $title, string $message): void
    {
        if (class_exists(Notification::class)) {
            Notification::title($title)->message($message)->show();
        }
    }

    private function resetFeedback(): void
    {
        $this->statusMessage = null;
        $this->errorMessage = null;
    }

    public function render()
    {
        return view('components.sync-manager');
    }
};
?>

<div>
    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Synchronisation manuelle (JSON)</h5>
            @if ($lastFilePath)
                <small class="text-muted text-truncate" style="max-width: 340px;" title="{{ $lastFilePath }}">
                    {{ basename($lastFilePath) }}
                </small>
            @endif
        </div>

        <div class="card-body">
            {{-- Options d'export --}}
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="onlyUnsynced" wire:model="onlyUnsynced">
                        <label class="form-check-label" for="onlyUnsynced">
                            Exporter uniquement les lignes non synchronisées ou modifiées (<code>unsynced()</code>)
                        </label>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="markAsSynced" wire:model="markAsSynced">
                        <label class="form-check-label" for="markAsSynced">
                            Marquer les lignes exportées comme synchronisées (<code>synced_at</code>)
                        </label>
                    </div>
                </div>
            </div>

            {{-- Boutons d'action --}}
            <div class="d-flex flex-wrap gap-2 mb-4">
                <button type="button" class="btn btn-primary" wire:click="exportData" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="exportData">Exporter vers un fichier JSON</span>
                    <span wire:loading wire:target="exportData">Export en cours...</span>
                </button>

                <button type="button" class="btn btn-success" wire:click="importData" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="importData">Importer un fichier JSON</span>
                    <span wire:loading wire:target="importData">Import en cours...</span>
                </button>
            </div>

            {{-- Messages de statut ou d'erreur --}}
            @if ($statusMessage)
                <div class="alert alert-success py-2">{{ $statusMessage }}</div>
            @endif

            @if ($errorMessage)
                <div class="alert alert-danger py-2">{{ $errorMessage }}</div>
            @endif

            {{-- Résumé par table --}}
            @if (!empty($summary))
                <div class="table-responsive mt-3">
                    <table class="table table-sm table-bordered table-striped align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Table</th>
                                <th class="text-end">Insérées / Exportées</th>
                                <th class="text-end">Mises à jour</th>
                                <th class="text-end">Ignorées</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($summary as $table => $counts)
                                <tr>
                                    <td><code>{{ $table }}</code></td>
                                    <td class="text-end">{{ $counts['inserted'] ?? 0 }}</td>
                                    <td class="text-end">{{ $counts['updated'] ?? 0 }}</td>
                                    <td class="text-end">{{ $counts['skipped'] ?? 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
