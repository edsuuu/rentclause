<?php

declare(strict_types=1);

namespace App\Services\Properties;

use App\Exceptions\PhotoException;
use App\Models\Property;
use App\Models\PropertyPhoto;
use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * O arquivo recebido nunca é guardado: a imagem é aberta, girada, reduzida e gravada de novo em JPEG. O
 * que não é imagem, e a localização que o celular põe na foto, ficam para trás.
 */
final class StorePropertyPhoto
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    public const int MAX_PHOTOS = 12;

    /** Abrir uma imagem gasta quatro bytes por ponto, qualquer que seja o tamanho do arquivo. */
    private const int MAX_PIXELS = 25_000_000;

    private const int MAX_SIDE = 1600;

    private const int JPEG_QUALITY = 82;

    /**
     * @throws PhotoException
     * @throws Throwable
     */
    public function store(Property $property, string $contents): PropertyPhoto
    {
        if ($property->photos()->count() >= self::MAX_PHOTOS) {
            throw new PhotoException('Cada imóvel guarda até '.self::MAX_PHOTOS.' fotos. Apague uma para enviar outra.');
        }

        $image = $this->shrink($this->open($contents));
        $image = $this->rotate($image, $contents);
        $path = "properties/{$property->id}/".Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $this->jpeg($image));

        try {
            return $property->photos()->create(['path' => $path, 'width' => imagesx($image), 'height' => imagesy($image)]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            Log::channel('daily')->error('[ERRO] a foto do imóvel não pôde ser registrada', ['exception' => $exception, 'property_id' => $property->id]);

            throw $exception;
        }
    }

    /**
     * O tipo vem dos bytes, nunca do nome nem do que o navegador diz.
     *
     * @throws PhotoException
     */
    private function open(string $contents): GdImage
    {
        if (strlen($contents) > self::MAX_BYTES) {
            throw new PhotoException('A foto passa de 10 MB. Envie uma menor.');
        }

        $size = @getimagesizefromstring($contents);
        if ($size === false || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new PhotoException('Este arquivo não é uma foto em JPEG, PNG ou WebP.');
        }

        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new PhotoException('A foto tem pontos demais. Envie uma de até 25 megapixels.');
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            throw new PhotoException('A foto está incompleta ou estragada. Envie outra.');
        }

        return $image;
    }

    private function shrink(GdImage $image): GdImage
    {
        $scale = min(1, self::MAX_SIDE / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));

        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $canvas;
    }

    /**
     * O celular grava a foto deitada e anota a posição. Como a anotação não é copiada, a imagem é girada.
     */
    private function rotate(GdImage $image, string $contents): GdImage
    {
        $stream = fopen('php://memory', 'r+b');
        if ($stream === false) {
            return $image;
        }

        fwrite($stream, $contents);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    private function jpeg(GdImage $image): string
    {
        ob_start();
        imagejpeg($image, null, self::JPEG_QUALITY);

        return (string) ob_get_clean();
    }
}
