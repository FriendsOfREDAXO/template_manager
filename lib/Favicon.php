<?php

namespace FriendsOfRedaxo\TemplateManager;

use rex_clang;
use rex_dir;
use rex_file;
use rex_logger;
use rex_media;
use rex_path;
use rex_url;
use rex_yrewrite;

/**
 * Website-Symbol (Favicon) und Web-App-Manifest je Domain – Feldtyp „favicon“.
 *
 *   tm_favicon: favicon|Website-Symbol und App||Symbol im Browser-Tab und auf dem Handy-Startbildschirm
 *
 * Quelle ist ein Bild aus dem Medienpool (PNG, JPG, WebP, GIF; SVG mit Imagick) oder ein Buchstaben-Symbol.
 * Beim Speichern der Einstellungen entstehen favicon.ico (16/32/48), PNG-Symbole (Browser, Apple, Android,
 * „maskable“) und site.webmanifest unter /assets/favicon/<domain-id>/. Im <head>:
 *
 *   <?= TemplateManager::faviconHead() ?>
 *
 * Gespeichert wird ein JSON-Objekt (mode, source, fit, letters, bg, fg, transparent, name, short_name,
 * theme_color, background_color).
 */
final class Favicon
{
    public const TYPE = 'favicon';

    private const SIZES = ['favicon-16x16.png' => 16, 'favicon-32x32.png' => 32, 'favicon-48x48.png' => 48, 'apple-touch-icon.png' => 180, 'icon-192.png' => 192, 'icon-512.png' => 512];

    public const DEFAULTS = [
        'mode' => 'letters',
        'source' => '',
        'fit' => 'contain',
        'padding' => '8',
        'transparent' => '0',
        'letters' => '',
        'bg' => '#1f2937',
        'fg' => '#ffffff',
        'name' => '',
        'short_name' => '',
        'theme_color' => '#ffffff',
        'background_color' => '#ffffff',
    ];

    /** @var list<string> Meldungen der letzten Erzeugung (für die Einstellungsseite) */
    private static array $messages = [];

    /** @return array<string, string> */
    public static function decode(string $value): array
    {
        $data = json_decode($value, true);
        $data = is_array($data) ? $data : [];
        $out = self::DEFAULTS;
        foreach (self::DEFAULTS as $key => $default) {
            if (isset($data[$key]) && is_scalar($data[$key])) {
                $out[$key] = trim((string) $data[$key]);
            }
        }
        $out['mode'] = in_array($out['mode'], ['image', 'letters'], true) ? $out['mode'] : 'letters';
        $out['fit'] = in_array($out['fit'], ['contain', 'cover'], true) ? $out['fit'] : 'contain';
        $out['padding'] = (string) max(0, min(30, (int) $out['padding']));
        $out['transparent'] = '1' === $out['transparent'] ? '1' : '0';
        foreach (['bg', 'fg', 'theme_color', 'background_color'] as $key) {
            $out[$key] = preg_match('/^#[0-9a-f]{6}$/i', $out[$key]) ? strtolower($out[$key]) : self::DEFAULTS[$key];
        }
        $out['letters'] = mb_substr($out['letters'], 0, 2);
        $out['short_name'] = mb_substr($out['short_name'], 0, 12);

        return $out;
    }

    public static function dir(int $domainId): string
    {
        return rex_path::frontend('assets/favicon/' . $domainId . '/');
    }

    public static function url(int $domainId, string $file): string
    {
        return rex_url::frontend('assets/favicon/' . $domainId . '/' . $file);
    }

    public static function isGenerated(int $domainId): bool
    {
        return is_file(self::dir($domainId) . 'site.webmanifest');
    }

    /** Cache-Schlüssel der erzeugten Dateien (Zeitpunkt der Erzeugung) */
    public static function version(int $domainId): string
    {
        $file = self::dir($domainId) . 'site.webmanifest';

        return is_file($file) ? (string) filemtime($file) : '';
    }

    /** @return list<string> */
    public static function messages(): array
    {
        $messages = self::$messages;
        self::$messages = [];

        return $messages;
    }

    /**
     * Nach dem Speichern: für Felder vom Typ „favicon“ die Dateien der Domain neu erzeugen (nur Startsprache).
     *
     * @param array<string, mixed> $settings gespeicherte Werte
     */
    public static function afterSave(int $templateId, int $domainId, int $clangId, array $settings): void
    {
        if ($clangId !== rex_clang::getStartId()) {
            return;
        }
        $definitions = TemplateParser::getTemplateSettings($templateId)['settings'] ?? [];
        foreach ($definitions as $key => $definition) {
            if (self::TYPE !== ($definition['type'] ?? '') || !array_key_exists($key, $settings)) {
                continue;
            }
            $value = (string) $settings[$key];
            if ('' === trim($value) || '{}' === trim($value)) {
                self::remove($domainId);
                continue;
            }
            try {
                self::generate($domainId, self::decode($value));
                self::$messages[] = 'Website-Symbol erzeugt. Im Browser-Tab erscheint es nach dem Neuladen, manchmal erst nach dem Leeren des Browser-Caches.';
            } catch (\Throwable $e) {
                rex_logger::logException($e);
                self::$messages[] = 'Website-Symbol konnte nicht erzeugt werden: ' . $e->getMessage();
            }
        }
    }

    /** Erzeugte Dateien einer Domain entfernen (Feld geleert) */
    public static function remove(int $domainId): void
    {
        if (is_dir(self::dir($domainId))) {
            rex_dir::delete(self::dir($domainId));
        }
    }

    /**
     * Alle Dateien einer Domain erzeugen.
     *
     * @param array<string, string> $s Einstellungen (decode())
     * @return list<string> erzeugte Dateien
     */
    public static function generate(int $domainId, array $s): array
    {
        if (!function_exists('imagecreatetruecolor')) {
            throw new \RuntimeException('Die PHP-Erweiterung GD fehlt.');
        }
        $dir = self::dir($domainId);
        rex_dir::create($dir);
        if ('' === $s['letters']) {
            $s['letters'] = mb_strtoupper(mb_substr('' !== $s['name'] ? $s['name'] : self::domainName($domainId), 0, 1));
        }

        $master = self::master($s, 512, false);
        $files = [];
        $pngs = [];
        foreach (self::SIZES as $name => $size) {
            $img = self::resize($master, $size);
            // Apple-Symbol ohne Transparenz, sonst füllt iOS schwarz
            if ('apple-touch-icon.png' === $name) {
                $img = self::flatten($img, '1' === $s['transparent'] ? $s['background_color'] : $s['bg']);
            }
            $png = self::png($img);
            rex_file::put($dir . $name, $png);
            $files[] = $name;
            if (in_array($size, [16, 32, 48], true)) {
                $pngs[$size] = $png;
            }
        }
        rex_file::put($dir . 'icon-maskable-512.png', self::png(self::master($s, 512, true)));
        $files[] = 'icon-maskable-512.png';

        rex_file::put($dir . 'favicon.ico', self::ico($pngs));
        $files[] = 'favicon.ico';

        $name = '' !== $s['name'] ? $s['name'] : self::domainName($domainId);
        // absolute Pfade der Domain (beim Speichern im Backend liefert rex_url::frontend() relative Pfade)
        $root = self::rootPath($domainId);
        $icon = static fn (string $file): string => $root . 'assets/favicon/' . $domainId . '/' . $file;
        rex_file::put($dir . 'site.webmanifest', (string) json_encode([
            'name' => $name,
            'short_name' => '' !== $s['short_name'] ? $s['short_name'] : mb_substr($name, 0, 12),
            'lang' => 'de',
            'start_url' => $root,
            'scope' => $root,
            'display' => 'standalone',
            'theme_color' => $s['theme_color'],
            'background_color' => $s['background_color'],
            'icons' => [
                ['src' => $icon('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => $icon('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => $icon('icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $files[] = 'site.webmanifest';
        rex_file::put($dir . 'meta.json', (string) json_encode(['theme_color' => $s['theme_color']]));

        return $files;
    }

    /** Einbindung im <head> der aktuellen (oder angegebenen) Domain; leer, wenn nichts erzeugt wurde */
    public static function head(?int $domainId = null): string
    {
        $domainId ??= self::currentDomainId();
        if (!self::isGenerated($domainId)) {
            return '';
        }
        $v = '?v=' . self::version($domainId);
        $u = static fn (string $file): string => rex_escape(self::url($domainId, $file) . $v);
        $meta = json_decode((string) @file_get_contents(self::dir($domainId) . 'meta.json'), true);
        $theme = is_array($meta) && preg_match('/^#[0-9a-f]{6}$/i', (string) ($meta['theme_color'] ?? '')) ? $meta['theme_color'] : '';

        return '<link rel="icon" href="' . $u('favicon.ico') . '" sizes="48x48">' . "\n"
            . '<link rel="icon" type="image/png" sizes="32x32" href="' . $u('favicon-32x32.png') . '">' . "\n"
            . '<link rel="apple-touch-icon" sizes="180x180" href="' . $u('apple-touch-icon.png') . '">' . "\n"
            . '<link rel="manifest" href="' . $u('site.webmanifest') . '">' . "\n"
            . ('' !== $theme ? '<meta name="theme-color" content="' . rex_escape($theme) . '">' . "\n" : '');
    }

    public static function currentDomainId(): int
    {
        if (!class_exists(rex_yrewrite::class)) {
            return 0;
        }
        $domain = rex_yrewrite::getCurrentDomain() ?? rex_yrewrite::getDefaultDomain();

        return (int) ($domain?->getId() ?? 0);
    }

    /** Pfad der Website ab Domain-Wurzel, z. B. „/“ oder „/unterordner/“ */
    private static function rootPath(int $domainId): string
    {
        $url = '';
        if (class_exists(rex_yrewrite::class) && ($domain = rex_yrewrite::getDomainById($domainId))) {
            $url = $domain->getUrl();
        } else {
            $url = (string) \rex::getServer();
        }
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/');

        return '/' . trim($path, '/') . ('/' === $path || '' === trim($path, '/') ? '' : '/');
    }

    private static function domainName(int $domainId): string
    {
        if (class_exists(rex_yrewrite::class) && ($domain = rex_yrewrite::getDomainById($domainId))) {
            return (string) parse_url($domain->getUrl(), PHP_URL_HOST);
        }

        return (string) \rex::getServerName();
    }

    /** Quadratisches Ausgangsbild: Bild aus dem Medienpool oder Buchstaben-Symbol */
    private static function master(array $s, int $size, bool $maskable): \GdImage
    {
        $img = self::canvas($size);
        $bg = imagecolorallocate($img, ...self::rgb($s['bg']));
        $transparent = 'image' === $s['mode'] && '1' === $s['transparent'] && !$maskable;

        // maskable: volle Fläche, Inhalt in der sicheren Zone (80 %)
        $inner = $maskable ? (int) round($size * .8) : $size;
        $offset = (int) (($size - $inner) / 2);
        if ($maskable) {
            imagefilledrectangle($img, 0, 0, $size, $size, $bg);
        }

        if ('image' === $s['mode']) {
            $src = self::source($s['source']);
            if (!$transparent && !$maskable) {
                self::roundedRect($img, 0, 0, $size, $size, (int) round($size * .18), $bg);
            }
            $w = imagesx($src);
            $h = imagesy($src);
            if ('cover' === $s['fit']) {
                $side = min($w, $h);
                imagecopyresampled($img, $src, $offset, $offset, (int) (($w - $side) / 2), (int) (($h - $side) / 2), $inner, $inner, $side, $side);
            } else {
                $pad = (int) round($inner * ((int) $s['padding']) / 100);
                $box = $inner - 2 * $pad;
                $scale = min($box / $w, $box / $h);
                $dw = max(1, (int) round($w * $scale));
                $dh = max(1, (int) round($h * $scale));
                imagecopyresampled($img, $src, $offset + (int) (($inner - $dw) / 2), $offset + (int) (($inner - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
            }

            return $img;
        }

        if (!$maskable) {
            self::roundedRect($img, 0, 0, $size, $size, (int) round($size * .18), $bg);
        }
        $fg = imagecolorallocate($img, ...self::rgb($s['fg']));
        $letters = '' !== $s['letters'] ? $s['letters'] : '?';
        $font = rex_path::addon('template_manager', 'data/fonts/Lato-Bold.ttf');
        if (function_exists('imagettftext') && is_file($font)) {
            $pt = $inner * (mb_strlen($letters) > 1 ? .40 : .56);
            $box = imagettfbbox($pt, 0, $font, $letters);
            $x = (int) round(($size - ($box[2] - $box[0])) / 2 - $box[0]);
            $y = (int) round(($size - ($box[1] - $box[7])) / 2 - $box[7]);
            imagettftext($img, $pt, 0, $x, $y, $fg, $font, $letters);
        } else {
            imagestring($img, 5, (int) ($size / 2 - 8), (int) ($size / 2 - 7), $letters, $fg);
        }

        return $img;
    }

    /** Bild aus dem Medienpool laden (SVG über Imagick) */
    private static function source(string $file): \GdImage
    {
        $media = '' !== $file ? rex_media::get($file) : null;
        $path = $media ? rex_path::media($media->getFileName()) : '';
        if (!$media || !is_file($path)) {
            throw new \RuntimeException('Bitte ein Bild aus dem Medienpool wählen.');
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ('svg' === $ext) {
            if (!extension_loaded('imagick')) {
                throw new \RuntimeException('SVG braucht die PHP-Erweiterung Imagick. Bitte das Symbol als PNG (mind. 512 × 512 Pixel) hochladen.');
            }
            $im = new \Imagick();
            $im->setBackgroundColor(new \ImagickPixel('transparent'));
            $im->setResolution(600, 600);
            $im->readImage($path);
            $im->setImageFormat('png32');
            $im->trimImage(0);
            $blob = $im->getImageBlob();
            $im->clear();
        } else {
            $blob = (string) file_get_contents($path);
        }
        $img = @imagecreatefromstring($blob);
        if (!$img) {
            throw new \RuntimeException('Das Bild „' . $file . '“ lässt sich nicht lesen. Möglich sind PNG, JPG, WebP, GIF und SVG.');
        }
        imagesavealpha($img, true);

        return $img;
    }

    private static function canvas(int $size): \GdImage
    {
        $img = imagecreatetruecolor($size, $size);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);

        return $img;
    }

    private static function png(\GdImage $img): string
    {
        ob_start();
        imagepng($img, null, 9);

        return (string) ob_get_clean();
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        return array_map('intval', sscanf($hex, '#%02x%02x%02x') ?: [0, 0, 0]);
    }

    private static function roundedRect(\GdImage $img, int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        imagefilledrectangle($img, $x + $r, $y, $x + $w - $r, $y + $h, $color);
        imagefilledrectangle($img, $x, $y + $r, $x + $w, $y + $h - $r, $color);
        foreach ([[$x + $r, $y + $r], [$x + $w - $r - 1, $y + $r], [$x + $r, $y + $h - $r - 1], [$x + $w - $r - 1, $y + $h - $r - 1]] as [$cx, $cy]) {
            imagefilledellipse($img, $cx, $cy, $r * 2, $r * 2, $color);
        }
    }

    private static function resize(\GdImage $src, int $size): \GdImage
    {
        $img = self::canvas($size);
        imagealphablending($img, false);
        imagecopyresampled($img, $src, 0, 0, 0, 0, $size, $size, imagesx($src), imagesy($src));

        return $img;
    }

    private static function flatten(\GdImage $src, string $bg): \GdImage
    {
        $img = imagecreatetruecolor(imagesx($src), imagesy($src));
        imagefill($img, 0, 0, imagecolorallocate($img, ...self::rgb($bg)));
        imagecopy($img, $src, 0, 0, 0, 0, imagesx($src), imagesy($src));

        return $img;
    }

    /** ICO mit eingebetteten PNG (16/32/48) @param array<int, string> $pngs */
    private static function ico(array $pngs): string
    {
        ksort($pngs);
        $head = pack('vvv', 0, 1, count($pngs));
        $dir = '';
        $data = '';
        $offset = 6 + 16 * count($pngs);
        foreach ($pngs as $size => $png) {
            $dir .= pack('CCCCvvVV', $size >= 256 ? 0 : $size, $size >= 256 ? 0 : $size, 0, 0, 1, 32, strlen($png), $offset);
            $data .= $png;
            $offset += strlen($png);
        }

        return $head . $dir . $data;
    }
}
