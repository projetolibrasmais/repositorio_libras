<?php

namespace App\Repositories\Eloquent;

use App\Helpers\StorageHelper;
use App\Models\Sinal;
use App\Rules\UniqueSlug;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SinalRepository extends BaseRepository
{
    /**
     * @var Sinal
     */
    protected $model;

    public function __construct(Sinal $model)
    {
        $this->model = $model;
    }

    /**
     * Get all records.
     */
    public function all($request = null, $perPage = 15): LengthAwarePaginator
    {
        $query = $this->model->query()->with(['video', 'categorias', 'imagens']);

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
    public function find(int $id): ?Sinal
    {
        return $this->model->withTrashed()->with(['video' => function ($query) {
            $query->withTrashed();
        }, 'categorias', 'imagens' => function ($query) {
            $query->withTrashed();
        }])->find($id);
    }

    /**
     * Find a record by its slug.
     */
    public function findBySlug(string $slug): ?Sinal
    {
        return $this->model->where('slug', $slug)->first();
    }

    public function create(array $data): Sinal
    {
        return $this->saveSignal(null, $data);
    }

    public function update(int $id, array $data): ?Sinal
    {
        return $this->saveSignal($id, $data);
    }

    private function saveSignal(?int $id, array $data): Sinal
    {
        Validator::make($data, ['palavra_portugues' => ['required', 'string', new UniqueSlug('sinais', $id)]])->validate();
        $newFiles = [];
        $oldVideoPath = null;
        try {
            $sinal = DB::transaction(function () use ($id, $data, &$newFiles, &$oldVideoPath) {
                $sinal = $id === null ? new Sinal : Sinal::lockForUpdate()->findOrFail($id);
                $attributes = collect($data)->except(['video', 'imagens', 'categorias'])->all();
                $attributes['slug'] = Str::slug($data['palavra_portugues']);
                $sinal->fill($attributes)->save();

                if (! empty($data['video'])) {
                    $videoPath = StorageHelper::uploadVideo($data['video']);
                    $newFiles[] = $videoPath;
                    $oldVideoPath = $sinal->video?->url_video;
                    $sinal->video()->updateOrCreate(['sinal_id' => $sinal->id], ['url_video' => $videoPath]);
                }
                foreach ($data['imagens'] ?? [] as $image) {
                    $path = StorageHelper::uploadImage($image);
                    $newFiles[] = $path;
                    $sinal->imagens()->create(['url_imagem' => $path]);
                }
                if (array_key_exists('categorias', $data)) {
                    $sinal->categorias()->sync($data['categorias']);
                }

                return $sinal;
            });
        } catch (\Throwable $exception) {
            Storage::disk('sinais')->delete($newFiles);
            throw $exception;
        }

        if ($oldVideoPath) {
            StorageHelper::deleteVideo($oldVideoPath);
        }

        return $sinal->refresh();
    }

    public function delete(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $sinal = Sinal::findOrFail($id);
            $sinal->video?->delete();
            foreach ($sinal->imagens as $image) {
                $image->delete();
            }

            return $sinal->delete();
        });
    }

    public function restore(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $sinal = Sinal::onlyTrashed()->findOrFail($id);
            $sinal->restore();
            $sinal->video()->withTrashed()->restore();
            $sinal->imagens()->withTrashed()->restore();

            return true;
        });
    }

    public function forceDelete(int $id): bool
    {
        $paths = DB::transaction(function () use ($id) {
            $sinal = Sinal::withTrashed()->findOrFail($id);
            $video = $sinal->video()->withTrashed()->first();
            $images = $sinal->imagens()->withTrashed()->get();
            $paths = ['video' => $video?->url_video, 'images' => $images->pluck('url_imagem')->all()];
            $sinal->categorias()->detach();
            $video?->forceDelete();
            foreach ($images as $image) {
                $image->forceDelete();
            }
            $sinal->forceDelete();

            return $paths;
        });
        if ($paths['video']) {
            StorageHelper::deleteVideo($paths['video']);
        }
        foreach ($paths['images'] as $path) {
            StorageHelper::deleteImage($path);
        }

        return true;
    }

    public function forceDeleteImage(int $sinalId, int $imagemId): bool
    {
        $path = DB::transaction(function () use ($sinalId, $imagemId) {
            $image = Sinal::findOrFail($sinalId)->imagens()->findOrFail($imagemId);
            $path = $image->url_imagem;
            $image->forceDelete();

            return $path;
        });
        StorageHelper::deleteImage($path);

        return true;
    }
}
