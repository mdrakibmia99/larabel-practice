<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class MediaStorageService
{
    public function storeMany(Model $owner, array $files, string $folder): Collection
    {
        $stored = new Collection;

        try {
            foreach ($files as $file) {
                $stored->push($this->store($owner, $file, $folder));
            }
        } catch (Throwable $exception) {
            $stored->each(fn (Media $media) => $this->delete($media));
            throw $exception;
        }

        return $stored;
    }

    public function delete(Media $media): void
    {
        Storage::disk($media->disk)->delete($media->path);
        $media->delete();
    }

    public function replaceSingle(Model $owner, UploadedFile $file, string $folder): Media
    {
        $oldMedia = $owner->media()->first();
        $newMedia = $this->store($owner, $file, $folder);

        if ($oldMedia) {
            $this->delete($oldMedia);
        }

        return $newMedia;
    }

    private function store(Model $owner, UploadedFile $file, string $folder): Media
    {
        $disk = config('filesystems.default');
        $extension = $file->guessExtension() ?: 'bin';
        $path = trim($folder, '/').'/'.Str::uuid().'.'.$extension;
        $writtenPath = Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path));

        try {
            return $owner->media()->create([
                'disk' => $disk,
                'path' => $writtenPath,
                'url' => Storage::disk($disk)->url($writtenPath),
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'media_type' => $this->mediaType($file->getMimeType()),
                'size' => $file->getSize(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($writtenPath);
            throw $exception;
        }
    }

    private function mediaType(?string $mimeType): string
    {
        return match (true) {
            str_starts_with((string) $mimeType, 'image/') => 'image',
            str_starts_with((string) $mimeType, 'video/') => 'video',
            $mimeType === 'application/pdf' => 'pdf',
            default => 'document',
        };
    }
}
