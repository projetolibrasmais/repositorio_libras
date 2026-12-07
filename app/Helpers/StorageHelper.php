<?php

namespace App\Helpers;

use App\Models\Imagem;
use App\Models\Material;
use App\Models\Video;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StorageHelper
{
    public const ALLOWED_EXTENSIONS = ['mp4', 'avi', 'mov', 'wmv'];

    public const ALLOWED_IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public const ALLOWED_MATERIAL_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'odt', 'ods', 'odp'];

    public const MAX_FILE_SIZE = 51200;

    public const MAX_IMAGE_SIZE = 5120;

    public const MAX_MATERIAL_SIZE = 20480;

    private static function upload(UploadedFile $file, string $disk, string $directory, array $extensions, int $max, string $field): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $extensions, true) || $file->getSize() > $max * 1024) {
            throw ValidationException::withMessages([$field => 'Formato ou tamanho de arquivo não permitido.']);
        }

        try {
            $path = $file->storeAs($directory, Str::uuid().'.'.$extension, $disk);
        } catch (\Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages([$field => 'Não foi possível salvar o arquivo. Tente novamente.']);
        }
        if (! $path) {
            throw ValidationException::withMessages([$field => 'Não foi possível salvar o arquivo. Tente novamente.']);
        }

        return $path;
    }

    public static function uploadVideo(UploadedFile $file, ?string $customName = null, ?string $subdirectory = null): string
    {
        return self::upload($file, 'sinais', 'videos', self::ALLOWED_EXTENSIONS, self::MAX_FILE_SIZE, 'video');
    }

    public static function uploadImage(UploadedFile $file, ?string $customName = null, ?string $subdirectory = null): string
    {
        return self::upload($file, 'sinais', 'imagens', self::ALLOWED_IMAGE_EXTENSIONS, self::MAX_IMAGE_SIZE, 'imagens');
    }

    public static function uploadMaterial(UploadedFile $file, ?string $customName = null, ?string $subdirectory = null): string
    {
        return self::upload($file, 'public', 'materiais', self::ALLOWED_MATERIAL_EXTENSIONS, self::MAX_MATERIAL_SIZE, 'arquivo');
    }

    // Call only after the database change commits. Preserve files shared by older records.
    public static function deleteVideo(string $path): bool
    {
        return ! Video::withTrashed()->where('url_video', $path)->exists()
            && Storage::disk('sinais')->delete($path);
    }

    public static function deleteImage(string $path): bool
    {
        return ! Imagem::withTrashed()->where('url_imagem', $path)->exists()
            && Storage::disk('sinais')->delete($path);
    }

    public static function deleteMaterial(string $path): bool
    {
        return ! Material::withTrashed()->where('arquivo_path', $path)->exists()
            && Storage::disk('public')->delete($path);
    }

    public static function getMaterialUrl(?string $path): ?string
    {
        return $path && Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : null;
    }
}
