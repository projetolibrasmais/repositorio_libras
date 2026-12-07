<?php

namespace App\Repositories\Eloquent;

use App\Helpers\StorageHelper;
use App\Models\Material;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MaterialRepository extends BaseRepository
{
    /**
     * @var Material
     */
    protected $model;

    public function __construct(Material $model)
    {
        $this->model = $model;
    }

    /**
     * Get all records.
     */
    public function all($request = null, $perPage = 15): LengthAwarePaginator
    {
        $query = $this->model->query();

        if ($request) {
            $query->withDeletedFilter($request->get('show_deleted'));

            if ($request->filled('search')) {
                $query->search($request->search);
            }

            $query->applyFilters($request);

            $sortColumn = $request->get('sort', 'created_at');
            $sortDirection = $request->get('direction', 'desc');
            $query->orderByColumn($sortColumn, $sortDirection);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Find a record by its ID.
     */
    public function find(int $id): ?Material
    {
        return $this->model->withTrashed()->find($id);
    }

    public function create(array $data): Material
    {
        return $this->saveMaterial(null, $data);
    }

    public function update(int $id, array $data): Material
    {
        return $this->saveMaterial($id, $data);
    }

    private function saveMaterial(?int $id, array $data): Material
    {
        $newPath = null;
        $oldPath = null;
        try {
            $material = DB::transaction(function () use ($id, $data, &$newPath, &$oldPath) {
                $material = $id === null ? new Material : Material::lockForUpdate()->findOrFail($id);
                $attributes = collect($data)->except('arquivo')->all();
                if (! empty($data['arquivo'])) {
                    $newPath = StorageHelper::uploadMaterial($data['arquivo']);
                    $oldPath = $material->arquivo_path;
                    $attributes['arquivo_path'] = $newPath;
                    $attributes['tipo'] = strtolower($data['arquivo']->getClientOriginalExtension());
                    $attributes['tamanho'] = $this->formatBytes($data['arquivo']->getSize());
                }
                $material->fill($attributes)->save();

                return $material;
            });
        } catch (\Throwable $exception) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            throw $exception;
        }
        if ($oldPath) {
            StorageHelper::deleteMaterial($oldPath);
        }

        return $material;
    }

    /**
     * Delete a record.
     */
    public function delete(int $id): bool
    {
        $material = $this->find($id);

        if (! $material) {
            throw new \Exception('Material não encontrado.');
        }

        return $material->delete();
    }

    /**
     * Force delete a record.
     */
    public function forceDelete(int $id): bool
    {
        $material = $this->find($id);

        if (! $material) {
            throw new \Exception('Material não encontrado.');
        }

        $path = $material->arquivo_path;
        DB::transaction(fn () => $material->forceDelete());
        if ($path) {
            StorageHelper::deleteMaterial($path);
        }

        return true;
    }

    /**
     * Restore a soft-deleted record.
     */
    public function restore(int $id): bool
    {
        $material = $this->find($id);

        if (! $material) {
            throw new \Exception('Material não encontrado.');
        }

        return $material->restore();
    }

    /**
     * Bulk delete records.
     */
    public function bulkDelete(array $ids): bool
    {
        return $this->model->whereIn('id', $ids)->delete();
    }

    /**
     * Bulk restore records.
     */
    public function bulkRestore(array $ids): bool
    {
        return $this->model->whereIn('id', $ids)->restore();
    }

    /**
     * Bulk force delete records.
     */
    public function bulkForceDelete(array $ids): bool
    {
        foreach ($ids as $id) {
            $this->forceDelete((int) $id);
        }

        return true;
    }

    /**
     * Format bytes to human-readable format.
     */
    private function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $bytes > 1024; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision).' '.$units[$i];
    }
}
