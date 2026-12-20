<?php

namespace App\Services;

use App\Models\MasterDataActivity;
use Illuminate\Database\Eloquent\Model;

class MasterDataActivityLogger
{
    public function record(
        Model $entity,
        string $entityType,
        string $action,
        array $changes
    ): MasterDataActivity {
        $user = auth()->user();
        $attributes = $entity->getAttributes();
        $entityName = match ($entityType) {
            'product' => trim(($attributes['code'] ?? '').' - '.($attributes['name'] ?? '')),
            default => (string) ($attributes['name'] ?? ''),
        };

        return MasterDataActivity::create([
            'actor_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Tidak diketahui',
            'actor_username' => $user?->username ?? 'Tidak diketahui',
            'actor_role' => $user?->role ?? 'Tidak diketahui',
            'entity_type' => $entityType,
            'entity_id' => $entity->getKey(),
            'entity_name' => $entityName,
            'action' => $action,
            'changes' => $changes,
        ]);
    }

    public function snapshotChanges(array $attributes, bool $deleted = false): array
    {
        $changes = [];

        foreach ($attributes as $field => $value) {
            if (in_array($field, ['id', 'created_at', 'updated_at'], true)) {
                continue;
            }

            $changes[$field] = $deleted
                ? ['old' => $value, 'new' => null]
                : ['old' => null, 'new' => $value];
        }

        return $changes;
    }

    public function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $newValue) {
            if (
                in_array($field, ['id', 'created_at', 'updated_at'], true) ||
                ($before[$field] ?? null) === $newValue
            ) {
                continue;
            }

            $changes[$field] = [
                'old' => $before[$field] ?? null,
                'new' => $newValue,
            ];
        }

        return $changes;
    }
}
