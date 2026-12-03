<?php

namespace FriendsOfRedaxo\TemplateManager\FieldRenderer;

use FriendsOfRedaxo\TemplateManager\AbstractFieldRenderer;
use FriendsOfRedaxo\TemplateManager\Favicon;

/**
 * Feldtyp „favicon“: Website-Symbol und Web-App-Manifest je Domain (siehe Favicon).
 *
 * Syntax: tm_favicon: favicon|Website-Symbol und App||Symbol im Browser-Tab und auf dem Handy-Startbildschirm
 */
class FaviconFieldRenderer extends AbstractFieldRenderer
{
    private static int $counter = 0;

    public function supports(string $type): bool
    {
        return Favicon::TYPE === $type;
    }

    public function render(array $setting, string $value, string $name, int $clangId): string
    {
        ++self::$counter;
        $id = 'tm-fav-' . self::$counter;
        $mediaId = 9000 + self::$counter;
        $s = Favicon::decode($value);
        $e = static fn (string $v): string => rex_escape($v);

        $html = $this->renderFormGroupStart($setting);
        $html .= '<div class="tm-favicon" id="' . $id . '">';
        $html .= '<input type="hidden" name="' . $name . '" class="tm-fav-value" value="' . $e($value) . '">';

        // Vorschau der erzeugten Dateien (Domain der Einstellungsseite)
        $domainId = rex_request('domain_id', 'int', Favicon::currentDomainId());
        if ($clangId === \rex_clang::getStartId() && Favicon::isGenerated($domainId)) {
            $v = '?v=' . Favicon::version($domainId);
            $html .= '<div class="tm-fav-preview">';
            foreach (['favicon-32x32.png' => 'Browser-Tab', 'apple-touch-icon.png' => 'iPhone / iPad', 'icon-192.png' => 'Android', 'icon-maskable-512.png' => 'Android, rund zugeschnitten'] as $file => $label) {
                $html .= '<figure><img src="' . $e(Favicon::url($domainId, $file) . $v) . '" alt="" class="' . ('icon-maskable-512.png' === $file ? 'is-mask' : '') . ('favicon-32x32.png' === $file ? ' is-tab' : '') . '"><figcaption>' . $label . '</figcaption></figure>';
            }
            $html .= '<figure><span class="tm-fav-home"><img src="' . $e(Favicon::url($domainId, 'apple-touch-icon.png') . $v) . '" alt=""><span>' . $e($s['short_name']) . '</span></span><figcaption>Handy-Startbildschirm</figcaption></figure>';
            $html .= '</div>';
        } elseif ($clangId === \rex_clang::getStartId()) {
            $html .= '<p class="text-muted"><i class="rex-icon fa-info-circle" aria-hidden="true"></i> Noch kein Symbol erzeugt – Felder ausfüllen und speichern.</p>';
        }

        $radio = static function (string $field, string $val, string $label) use ($s, $id, $e): string {
            return '<label class="radio-inline"><input type="radio" name="' . $id . '-' . $field . '" data-fav="' . $field . '" value="' . $e($val) . '"' . ($s[$field] === $val ? ' checked' : '') . '> ' . $label . '</label>';
        };
        $color = static function (string $field, string $label, string $help = '') use ($s, $id, $e): string {
            return '<div class="form-group"><label for="' . $id . '-' . $field . '">' . $label . '</label>'
                . '<input type="color" class="form-control tm-fav-color" id="' . $id . '-' . $field . '" data-fav="' . $field . '" value="' . $e($s[$field]) . '">'
                . ('' !== $help ? '<p class="help-block">' . $help . '</p>' : '') . '</div>';
        };

        $html .= '<div class="row"><div class="col-md-6">';
        $html .= '<div class="form-group"><span class="control-label">Symbol aus</span><div>' . $radio('mode', 'image', 'Bild aus dem Medienpool') . $radio('mode', 'letters', 'Buchstaben') . '</div></div>';

        $html .= '<div data-fav-for="image">';
        $html .= '<div class="form-group"><label>Bild</label>' . \rex_var_media::getWidget($mediaId, $id . '-source', $s['source'], ['types' => 'png,jpg,jpeg,webp,gif,svg']) . '<p class="help-block">Quadratisch und mindestens 512 × 512 Pixel. SVG wird umgerechnet.</p></div>';
        $html .= '<div class="form-group"><span class="control-label">Einpassen</span><div>' . $radio('fit', 'contain', 'ganz zeigen') . $radio('fit', 'cover', 'Fläche füllen (zuschneiden)') . '</div></div>';
        $html .= '<div class="row"><div class="col-xs-6"><div class="form-group"><label for="' . $id . '-padding">Rand in %</label><input type="number" min="0" max="30" class="form-control" id="' . $id . '-padding" data-fav="padding" value="' . $e($s['padding']) . '"></div></div>';
        $html .= '<div class="col-xs-6"><div class="checkbox" style="margin-top:28px"><label><input type="checkbox" data-fav="transparent" value="1"' . ('1' === $s['transparent'] ? ' checked' : '') . '> ohne Fläche (transparent)</label></div></div></div>';
        $html .= '</div>';

        $html .= '<div data-fav-for="letters"><div class="form-group"><label for="' . $id . '-letters">Buchstabe(n)</label><input class="form-control" id="' . $id . '-letters" data-fav="letters" maxlength="2" value="' . $e($s['letters']) . '"><p class="help-block">Ein oder zwei Zeichen. Leer = erster Buchstabe des Namens.</p></div></div>';
        $html .= '<div class="row"><div class="col-xs-6">' . $color('bg', 'Fläche') . '</div><div class="col-xs-6" data-fav-for="letters">' . $color('fg', 'Buchstaben') . '</div></div>';
        $html .= '</div><div class="col-md-6">';
        $html .= '<div class="form-group"><label for="' . $id . '-name">Name der App</label><input class="form-control" id="' . $id . '-name" data-fav="name" value="' . $e($s['name']) . '"><p class="help-block">Erscheint beim Installieren als App. Leer = Domain.</p></div>';
        $html .= '<div class="form-group"><label for="' . $id . '-short">Kurzname</label><input class="form-control" id="' . $id . '-short" data-fav="short_name" maxlength="12" value="' . $e($s['short_name']) . '"><p class="help-block">Unter dem Symbol auf dem Startbildschirm, höchstens 12 Zeichen.</p></div>';
        $html .= '<div class="row"><div class="col-xs-6">' . $color('theme_color', 'Farbe der Browserleiste') . '</div><div class="col-xs-6">' . $color('background_color', 'Hintergrund beim Start') . '</div></div>';
        $html .= '</div></div>';
        $html .= '</div>';

        $html .= $this->renderScript(<<<JS
(function () {
    var box = document.getElementById('{$id}');
    if (!box) return;
    var hidden = box.querySelector('.tm-fav-value');
    var media = document.getElementById('REX_MEDIA_{$mediaId}');
    function val(field) {
        var el = box.querySelector('[data-fav="' + field + '"]');
        if (!el) return '';
        if (el.type === 'radio') { var c = box.querySelector('[data-fav="' + field + '"]:checked'); return c ? c.value : ''; }
        if (el.type === 'checkbox') return el.checked ? '1' : '0';
        return el.value;
    }
    function sync() {
        var data = {};
        ['mode', 'fit', 'padding', 'transparent', 'letters', 'bg', 'fg', 'name', 'short_name', 'theme_color', 'background_color'].forEach(function (f) { data[f] = val(f); });
        data.source = media ? media.value : '';
        hidden.value = JSON.stringify(data);
        var mode = data.mode;
        box.querySelectorAll('[data-fav-for]').forEach(function (el) { el.hidden = el.getAttribute('data-fav-for') !== mode; });
    }
    box.addEventListener('change', sync);
    box.addEventListener('input', sync);
    if (media) { new MutationObserver(sync).observe(media, { attributes: true, attributeFilter: ['value'] }); media.addEventListener('change', sync); }
    var form = box.closest('form');
    if (form) form.addEventListener('submit', sync, true);
    sync();
})();
JS);
        $html .= $this->renderFormGroupEnd($setting);

        return $html;
    }
}
