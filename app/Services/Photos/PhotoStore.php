<?php

declare(strict_types=1);

namespace App\Services\Photos;

use App\Exceptions\PhotoException;
use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * O arquivo recebido nunca é guardado: a imagem é aberta, girada, reduzida e gravada de novo em JPEG. O
 * que não é imagem, e a localização que o celular põe na foto, ficam para trás.
 */
final class PhotoStore
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    /** Abrir uma imagem gasta quatro bytes por ponto, qualquer que seja o tamanho do arquivo. */
    private const int MAX_PIXELS = 25_000_000;

    private const int MAX_SIDE = 1600;

    private const int JPEG_QUALITY = 82;

    /**
     * Grava o arquivo e entrega os dados dele a $register, que cria a linha. Se a linha não entra, o arquivo sai.
     *
     * @template TResult
     *
     * @param  callable(array{path: string, width: int, height: int, sha256: string}): TResult  $register
     * @return TResult
     *
     * @throws PhotoException
     * @throws Throwable
     */
    public function store(string $folder, string $contents, callable $register): mixed
    {
        $image = $this->rotate($this->shrink($this->open($contents)), $contents);
        $jpeg = $this->jpeg($image);
        $path = "{$folder}/".Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $jpeg);

        try {
            return $register(['path' => $path, 'width' => imagesx($image), 'height' => imagesy($image), 'sha256' => hash('sha256', $jpeg)]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            Log::channel('daily')->warning('[WARN] a foto não foi registrada e o arquivo saiu do disco', ['exception' => $exception, 'folder' => $folder]);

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
