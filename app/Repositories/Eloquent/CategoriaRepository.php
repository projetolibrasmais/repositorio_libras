<?php

namespace App\Repositories\Eloquent;

use App\Models\Categoria;
use App\Rules\UniqueSlug;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CategoriaRepository extends BaseRepository
{
    /**
     * @var Categoria
     */
    protected $model;

    public function __construct(Categoria $model)
    {
        $this->model = $model;
    }

    /**
     * Get all records.
     */
    public function all($request = null, $perPage = 15): LengthAwarePaginator
    {
        $query = $this->model->newQuery();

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
    public function find(int $id): ?Categoria
    {
        return parent::find($id);
    }

    /**
     * Create a new record.
     */
    public function create(array $data): Categoria
    {
        Validator::make($data, ['nome' => [new UniqueSlug('categorias')]])->validate();
        $data['slug'] = Str::slug($data['nome']);

        return parent::create($data);

    }

    /**
     * Update a record by its ID.
     */
    public function update(int $id, array $data): ?Categoria
    {
        Validator::make($data, ['nome' => [new UniqueSlug('categorias', $id)]])->validate();
        $data['slug'] = Str::slug($data['nome']);

        return parent::update($id, $data);
    }

    /**
     * Delete a record by its ID.
     */
    public function delete(int $id): bool
    {
        $categoria = $this->find($id);

        if ($categoria->sinais()->withTrashed()->exists()) {
            return false;
        }

        return parent::delete($id);
    }

    /**
     * Restore a record.
     */
    public function restore(int $id): bool
    {
        return parent::restore($id);
    }

    /**
     * Force delete a record.
     */
    public function forceDelete(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $categoria = Categoria::onlyTrashed()->lockForUpdate()->findOrFail($id);
            if ($categoria->sinais()->withTrashed()->exists()) {
                return false;
            }

            return $categoria->forceDelete();
        });
    }
}
