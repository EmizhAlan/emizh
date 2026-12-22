<?php

declare(strict_types=1);

namespace Emizh\Classes;

/**
 * Генератор favicon.
 *
 * Из загруженного PNG собирает .ico без внешних библиотек и без GD:
 * PNG встраивается в ICO-контейнер как есть (формат PNG-in-ICO
 * поддерживается всеми современными браузерами и Windows Vista+).
 * SVG подключается напрямую через <link type="image/svg+xml">;
 * .ico из SVG получается только если на сервере доступен Imagick.
 */
final class Favicon
{
    /** Максимальный размер исходного изображения, байт. */
    private const MAX_SOURCE_BYTES = 2 * 1024 * 1024;

    /** Максимальная сторона PNG, пикселей. */
    private const MAX_SIZE = 4096;

    /**
     * Сгенерировать .ico из файла favicon в data/uploads/.
     *
     * @param string $relativePath Относительный путь, например 'uploads/favicon_ab12.png'
     * @return string|null Относительный путь к созданному .ico или null,
     *                     если источник не подходит или ICO собрать не удалось
     */
    public static function generate(string $relativePath): ?string
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (!str_starts_with($relativePath, 'uploads/')) {
            return null;
        }

        $name = basename($relativePath);
        if (preg_match('/^[a-zA-Z0-9_\-]+\.[a-zA-Z0-9]+$/', $name) !== 1) {
            return null;
        }

        $sourcePath = Storage::dataPath() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $name;
        if (!is_file($sourcePath) || filesize($sourcePath) > self::MAX_SOURCE_BYTES) {
            return null;
        }

        $data = @file_get_contents($sourcePath);
        if ($data === false || $data === '') {
            return null;
        }

        $icoData = null;
        if (self::isPng($data)) {
            $icoData = self::icoFromPng($data);
        } elseif (self::isSvg($data)) {
            $icoData = self::icoFromSvg($data);
        }

        if ($icoData === null) {
            return null;
        }

        $icoName = pathinfo($name, PATHINFO_FILENAME) . '.ico';
        $icoPath = Storage::dataPath() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $icoName;
        if (@file_put_contents($icoPath, $icoData) === false) {
            return null;
        }

        return 'uploads/' . $icoName;
    }

    /**
     * Данные PNG, начинается ли строка с сигнатуры PNG.
     */
    public static function isPng(string $data): bool
    {
        return str_starts_with($data, "\x89PNG\r\n\x1a\n");
    }

    /**
     * Содержимое похоже на SVG (тег <svg ...> и закрытие).
     */
    public static function isSvg(string $data): bool
    {
        return preg_match('/<svg[\s>]/i', $data) === 1 && stripos($data, '</svg>') !== false;
    }

    /**
     * Размеры PNG из заголовка IHDR или null, если файл не PNG.
     *
     * @return array{0: int, 1: int}|null [width, height]
     */
    public static function pngSize(string $data): ?array
    {
        if (!self::isPng($data) || strlen($data) < 24) {
            return null;
        }

        if (substr($data, 12, 4) !== 'IHDR') {
            return null;
        }

        $size = unpack('Nwidth/Nheight', substr($data, 16, 8));
        if ($size === false) {
            return null;
        }

        $width = (int) $size['width'];
        $height = (int) $size['height'];

        if ($width < 1 || $height < 1 || $width > self::MAX_SIZE || $height > self::MAX_SIZE) {
            return null;
        }

        return [$width, $height];
    }

    /**
     * Собрать ICO из PNG-данных (PNG-in-ICO).
     *
     * Стороны больше 256 записываются как 0 (=256) — браузеры
     * масштабируют PNG под указанный размер.
     */
    public static function icoFromPng(string $png): ?string
    {
        $size = self::pngSize($png);
        if ($size === null) {
            return null;
        }

        [$width, $height] = $size;

        $entryWidth = $width >= 256 ? 0 : $width;
        $entryHeight = $height >= 256 ? 0 : $height;

        // Заголовок: reserved=0, type=1 (ICO), count=1
        $header = pack('vvv', 0, 1, 1);

        // Запись: ширина, высота, цветов=0, reserved=0, planes=1, bpp=32,
        // размер данных, смещение (заголовок 6 + запись 16)
        $entry = pack(
            'CCCCvvVV',
            $entryWidth,
            $entryHeight,
            0,
            0,
            1,
            32,
            strlen($png),
            22
        );

        return $header . $entry . $png;
    }

    /**
     * .ico из SVG через Imagick (если расширение доступно).
     * Без Imagick SVG растеризовать нечем — возвращаем null.
     */
    private static function icoFromSvg(string $svg): ?string
    {
        if (!extension_loaded('imagick')) {
            return null;
        }

        try {
            $image = new \Imagick();
            $image->readImageBlob($svg);
            $image->setImageBackgroundColor(new \ImagickPixel('transparent'));
            $image->setImageFormat('png32');

            if ($image->getImageWidth() > 256 || $image->getImageHeight() > 256) {
                $image->resizeImage(256, 256, \Imagick::FILTER_LANCZOS, 1, true);
            }

            $png = $image->getImageBlob();
            $image->clear();
            $image->destroy();

            return self::icoFromPng($png);
        } catch (\Throwable) {
            return null;
        }
    }
}