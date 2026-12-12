<?php

declare(strict_types=1);

use App\Core\Media;
use App\Core\Uploader;
use App\Models\Setting;

/*
 * «Сжатие фотографий» (Производительность → Изображения, perf_image_compress).
 * Выключенная настройка отдаёт на сайте оригинал вместо WebP-копий и не
 * уменьшает новые загрузки. Копии на диске остаются: включение возвращает их
 * без пересборки. Миниатюры админки настройка не трогает.
 */

/** @return array{0: string, 1: list<string>} адрес оригинала и созданные файлы */
function photo_compress_fixture(): array
{
    $dir = APP_ROOT . '/public/uploads/public';
    $base = 'test-compress-' . bin2hex(random_bytes(4));
    $files = [];
    foreach (['.jpg', '.webp', '-400.webp', '-800.webp'] as $suffix) {
        $path = $dir . '/' . $base . $suffix;
        file_put_contents($path, 'x');
        chmod($path, 0644);
        $files[] = $path;
    }

    return ['/uploads/public/' . $base . '.jpg', $files];
}

test('Сжатие фотографий: выключенное отдаёт оригинал, включённое — WebP', function (): void {
    [$url, $files] = photo_compress_fixture();
    try {
        Setting::set(Media::COMPRESS_SETTING, '1');
        assert_contains('image/webp', Media::picture($url, 'Фото'), 'по умолчанию идут WebP-копии');
        assert_contains('image-set(', Media::cssImageSet($url));

        Setting::set(Media::COMPRESS_SETTING, '0');
        $html = Media::picture($url, 'Фото');
        assert_not_contains('image/webp', $html, 'выключено — без WebP-источников');
        assert_contains('src="' . $url . '"', $html, 'показан оригинал');
        assert_same('url("' . $url . '")', Media::cssImageSet($url), 'фон секции — тоже оригинал');
        assert_not_contains('.webp', Media::preloadLink($url));
        assert_contains('-400.webp', Media::thumbUrl($url), 'миниатюра админки остаётся лёгкой');
    } finally {
        foreach ($files as $f) {
            @unlink($f);
        }
    }
});

test('Сжатие фотографий: выключенное не уменьшает загруженный оригинал', function (): void {
    if (!function_exists('imagecreatetruecolor')) {
        skip_test('нет GD');
    }
    $dir = APP_ROOT . '/public/uploads/public';
    $base = $dir . '/test-compress-up-' . bin2hex(random_bytes(4));
    $make = static function (string $path): void {
        $img = imagecreatetruecolor(1300, 100);
        imagejpeg($img, $path, 90);
    };
    $cleanup = static function (string $b): void {
        foreach (glob($b . '*') ?: [] as $f) {
            @unlink($f);
        }
    };
    Setting::set('perf_image_max_width', '1200');
    try {
        Setting::set(Media::COMPRESS_SETTING, '0');
        $make($base . '.jpg');
        Uploader::optimizeImage($base . '.jpg');
        assert_same(1300, (getimagesize($base . '.jpg') ?: [0])[0], 'оригинал не тронут');
        assert_true(is_file($base . '-800.webp'), 'копии всё равно готовятся — на случай включения');
        $cleanup($base);

        Setting::set(Media::COMPRESS_SETTING, '1');
        $make($base . '.jpg');
        Uploader::optimizeImage($base . '.jpg');
        assert_same(1200, (getimagesize($base . '.jpg') ?: [0])[0], 'включено — уменьшается, как раньше');
    } finally {
        $cleanup($base);
    }
});
