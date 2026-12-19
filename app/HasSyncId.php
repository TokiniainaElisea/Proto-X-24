<?php

namespace App;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

trait HasSyncId
{
    /**
     * Initialise automatiquement le comportement du Trait sur le modèle.
     */
    public static function bootHasSyncId(): void
    {
        static::creating(function (Model $model) {
            if (empty($model->sync_id)) {
                $model->sync_id = (string) Str::uuid();
            }
        });
    }

    /**
     * Scope Eloquent : enregistrements jamais synchronisés ou modifiés depuis synced_at.
     */
    public function scopeUnsynced(Builder $query): Builder
    {
        $table = $this->getTable();
        $syncedCol = $table . '.synced_at';
        $updatedCol = $table . '.' . $this->getUpdatedAtColumn();

        return $query->where(function (Builder $q) use ($syncedCol, $updatedCol) {
            $q->whereNull($syncedCol);

            if ($this->usesTimestamps() && $this->getUpdatedAtColumn()) {
                $q->orWhereColumn($updatedCol, '>', $syncedCol);
            }
        });
    }

    /**
     * Marque l'enregistrement comme synchronisé sans déclencher updated_at.
     */
    public function markAsSynced(): bool
    {
        $timestamps = $this->timestamps;
        $this->timestamps = false;

        $saved = $this->forceFill([
            'synced_at' => now(),
        ])->save();

        $this->timestamps = $timestamps;

        return $saved;
    }

    /**
     * Indique si l'enregistrement n'a jamais été synchronisé ou a été modifié depuis.
     */
    public function needsSync(): bool
    {
        if (empty($this->synced_at)) {
            return true;
        }

        if ($this->usesTimestamps() && $this->getUpdatedAtColumn() && $this->{$this->getUpdatedAtColumn()}) {
            return $this->{$this->getUpdatedAtColumn()}->gt($this->synced_at);
        }

        return false;
    }
}