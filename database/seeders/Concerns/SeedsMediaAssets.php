<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait SeedsMediaAssets
{
    /** @var array<string, string|null> cache URL aset per file sumber dalam satu run */
    private array $uploadedUrls = [];

    /**
     * Unggah berkas dari database/seed-assets ke disk media dan kembalikan
     * URL publiknya. Mengembalikan null bila berkas tidak ada atau unggahan
     * gagal; konten teks tetap ter-seed tanpa foto.
     */
    private function seedAsset(string $relative, string $folder): ?string
    {
        if (array_key_exists($relative, $this->uploadedUrls)) {
            return $this->uploadedUrls[$relative];
        }

        $file = database_path('seed-assets/'.ltrim($relative, '/'));
        if (! is_file($file)) {
            $this->command?->warn("  [aset] Lewati {$relative}: berkas tidak ditemukan.");

            return $this->uploadedUrls[$relative] = null;
        }

        $content = file_get_contents($file);
        if ($content === false) {
            return $this->uploadedUrls[$relative] = null;
        }

        $diskName = (string) config('filesystems.media_disk', 'public');
        $disk = Storage::disk($diskName);
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $path = trim($folder, '/').'/'.Str::uuid()->toString().'.'.$extension;

        $stored = false;
        $lastError = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $stored = $disk->put($path, $content);
            } catch (\Throwable $exception) {
                $stored = false;
                $lastError = $exception->getMessage();
            }

            if ($stored) {
                break;
            }

            if ($attempt < 3) {
                usleep(250000);
            }
        }

        if (! $stored) {
            $detail = $lastError ? " ({$lastError})" : '';
            $this->command?->warn("  [aset] Gagal unggah {$relative} ke disk {$diskName}{$detail}.");

            return $this->uploadedUrls[$relative] = null;
        }

        $url = $disk->url($path);
        // URL harus memuat path berkas; bila tidak (mis. konfigurasi disk
        // bermasalah), jangan simpan URL rusak.
        if (! $url || ! str_contains($url, $path)) {
            $this->command?->warn("  [aset] URL tidak valid untuk {$relative}.");

            return $this->uploadedUrls[$relative] = null;
        }

        return $this->uploadedUrls[$relative] = $url;
    }
}
