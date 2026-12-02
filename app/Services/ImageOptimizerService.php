<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Compresse et redimensionne automatiquement les photos uploadées (GD natif PHP)
 * afin d'accélérer le chargement mobile (3G/4G) et d'économiser l'espace disque.
 * Retourne toujours un chemin valide avec repli automatique sur store() en cas d'erreur.
 */
class ImageOptimizerService
{
    public function storeOptimized(
        UploadedFile $file,
        string $directory,
        string $disk = 'public',
        int $maxDimension = 1400,
        int $quality = 80
    ): string {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return $file->store($directory, $disk);
        }

        $mime = strtolower((string) $file->getMimeType());
        if (! in_array($mime, ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'], true)) {
            return $file->store($directory, $disk);
        }

        try {
            $raw = @file_get_contents($file->getRealPath());
            if ($raw === false || $raw === '') {
                return $file->store($directory, $disk);
            }

            $src = @imagecreatefromstring($raw);
            if ($src === false) {
                return $file->store($directory, $disk);
            }

            // Corrige l'orientation EXIF des photos prises sur smartphone
            if (in_array($mime, ['image/jpeg', 'image/jpg'], true) && function_exists('exif_read_data')) {
                $exif = @exif_read_data($file->getRealPath());
                $orientation = (int) ($exif['Orientation'] ?? 1);
                if ($orientation === 3) {
                    $src = imagerotate($src, 180, 0);
                } elseif ($orientation === 6) {
                    $src = imagerotate($src, -90, 0);
                } elseif ($orientation === 8) {
                    $src = imagerotate($src, 90, 0);
                }
            }

            $origW = imagesx($src);
            $origH = imagesy($src);
            if ($origW <= 0 || $origH <= 0) {
                imagedestroy($src);

                return $file->store($directory, $disk);
            }

            $targetW = $origW;
            $targetH = $origH;
            if ($origW > $maxDimension || $origH > $maxDimension) {
                if ($origW >= $origH) {
                    $targetW = $maxDimension;
                    $targetH = max(1, (int) round(($origH * $maxDimension) / $origW));
                } else {
                    $targetH = $maxDimension;
                    $targetW = max(1, (int) round(($origW * $maxDimension) / $origH));
                }
            }

            $dst = imagecreatetruecolor($targetW, $targetH);
            // Fond blanc propre pour les PNG/WebP transparents convertis en JPEG
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $white);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);

            ob_start();
            imagejpeg($dst, null, max(50, min(92, $quality)));
            $encoded = ob_get_clean();

            imagedestroy($src);
            imagedestroy($dst);

            if (! is_string($encoded) || $encoded === '') {
                return $file->store($directory, $disk);
            }

            $dir = trim($directory, '/');
            $filename = Str::random(40).'.jpg';
            $path = ($dir !== '' ? $dir.'/' : '').$filename;

            Storage::disk($disk)->put($path, $encoded);

            return $path;
        } catch (\Throwable) {
            return $file->store($directory, $disk);
        }
    }
}
