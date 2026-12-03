<?php

namespace FriendsOfRedaxo\TemplateManager;

use rex_addon;
use rex_extension;
use rex_extension_point;

/**
 * Field Renderer Manager
 * 
 * Verwaltet Field Renderer und ruft den passenden Renderer für einen Feldtyp auf
 */
class FieldRendererManager
{
    /**
     * @var FieldRendererInterface[]|null
     */
    private static ?array $renderers = null;
    
    /**
     * Initialisiert die Standard-Renderer
     * 
     * @return void
     */
    private static function initRenderers(): void
    {
        if (self::$renderers !== null) {
            return;
        }
        
        // Standard-Renderer registrieren
        self::$renderers = [
            new FieldRenderer\InputFieldRenderer(),
            new FieldRenderer\TextareaFieldRenderer(),
            new FieldRenderer\SelectFieldRenderer(),
            new FieldRenderer\CheckboxFieldRenderer(),
            new FieldRenderer\MediaFieldRenderer(),
            new FieldRenderer\LinkFieldRenderer(),
            new FieldRenderer\CategoryFieldRenderer(),
            new FieldRenderer\CategoryListFieldRenderer(),
            new FieldRenderer\ExternalLinklistFieldRenderer(),
            new FieldRenderer\SocialLinksFieldRenderer(),
            new FieldRenderer\OpeningHoursFieldRenderer(),
            new FieldRenderer\GeoFieldRenderer(),
            new FieldRenderer\NoticeFieldRenderer(),
            new FieldRenderer\FaviconFieldRenderer(),
        ];
        
        // Extension Point: Externe Addons können eigene Renderer registrieren
        self::$renderers = rex_extension::registerPoint(new rex_extension_point(
            'TEMPLATE_MANAGER_FIELD_RENDERERS',
            self::$renderers,
            []
        ));
        
        // Type-Safety: Stelle sicher, dass Extension Point ein Array zurückgibt
        if (!is_array(self::$renderers)) {
            throw new \RuntimeException('Extension point TEMPLATE_MANAGER_FIELD_RENDERERS must return array of FieldRendererInterface instances');
        }
    }
    
    /**
     * Rendert ein Setting-Feld
     * 
     * @param array $setting Setting-Array mit keys: key, type, label, default, description, options
     * @param string $value Aktueller Wert
     * @param int $clangId Sprach-ID
     * @return string HTML
     */
    public static function renderField(array $setting, string $value, int $clangId): string
    {
        self::initRenderers();
        
        $name = 'settings[' . $clangId . '][' . $setting['key'] . ']';
        
        // Passenden Renderer finden
        foreach (self::$renderers as $renderer) {
            if ($renderer->supports($setting['type'])) {
                return $renderer->render($setting, $value, $name, $clangId);
            }
        }
        
        // Fallback: Unbekannter Feldtyp
        $addon = rex_addon::get('template_manager');
        
        $html = '<div class="form-group">';
        $html .= '<label class="control-label">' . \rex_escape($setting['label']) . '</label>';
        $html .= '<div class="alert alert-danger">';
        $html .= '<i class="rex-icon fa-exclamation-triangle"></i> ';
        $html .= 'Unbekannter Feldtyp: <code>' . \rex_escape($setting['type']) . '</code>';
        $html .= '</div>';
        $html .= '<p class="help-block">';
        $html .= 'Bitte prüfen Sie, ob ein Addon installiert werden muss, das diesen Feldtyp bereitstellt.';
        $html .= '</p>';
        $html .= '<input type="hidden" name="' . $name . '" value="">';
        $html .= '</div>';
        
        return $html;
    }
    
    /** Feldtypen, die schmal genug für zwei Spalten sind – alle übrigen nehmen die volle Breite */
    private const NARROW_TYPES = [
        'text', 'email', 'url', 'tel', 'number', 'date', 'datetime-local', 'time', 'color',
        'select', 'colorselect', 'sqlselect', 'checkbox', 'link', 'article', 'media', 'category',
    ];

    /** Feldtypen, die sich gefahrlos auf den Standardwert zurücksetzen lassen */
    private const RESETTABLE_TYPES = [
        'text', 'email', 'url', 'tel', 'number', 'date', 'datetime-local', 'time', 'color',
        'textarea', 'select', 'colorselect', 'checkbox',
    ];

    /**
     * Feld samt Hülle für die Einstellungsseiten: Breite im Raster, „Standard wiederherstellen“.
     *
     * @param array<string, mixed> $setting
     * @param string $class zusätzliche CSS-Klassen
     * @param array<string, string> $attributes zusätzliche Attribute der Hülle (z. B. id, data-tm-field)
     */
    public static function renderFieldBlock(array $setting, string $value, int $clangId, string $class = '', array $attributes = []): string
    {
        $classes = 'tm-field' . (self::isWide((string) $setting['type']) ? ' tm-field--wide' : '') . ('' !== $class ? ' ' . $class : '');
        $html = '<div class="' . rex_escape($classes) . '"';
        foreach ($attributes as $name => $attrValue) {
            $html .= ' ' . rex_escape($name) . '="' . rex_escape($attrValue) . '"';
        }
        $html .= '>';
        $html .= self::renderField($setting, $value, $clangId);
        $html .= self::renderResetControl($setting, $value);
        $html .= '</div>';

        return $html;
    }

    /** Nimmt der Feldtyp die volle Breite ein? (Textbereiche, Listen, Öffnungszeiten, Hinweise …) */
    public static function isWide(string $type): bool
    {
        return !in_array($type, self::NARROW_TYPES, true);
    }

    /**
     * „Standard wiederherstellen“ – nur sichtbar, solange der Wert vom Standard abweicht (Umschalten per JS).
     *
     * @param array<string, mixed> $setting
     */
    public static function renderResetControl(array $setting, string $value): string
    {
        $type = (string) $setting['type'];
        $default = (string) ($setting['default'] ?? '');
        if ('color' === $type) {
            $default = strtolower($default);
            $value = '' === $value ? $default : strtolower($value);
        }
        if (!in_array($type, self::RESETTABLE_TYPES, true) || ('' === $default && 'checkbox' !== $type)) {
            return '';
        }
        $addon = rex_addon::get('template_manager');
        if ('checkbox' === $type) {
            $isOn = static fn (string $v): bool => in_array($v, ['1', 'true'], true);
            $default = $isOn($default) ? '1' : '';
            $value = $isOn($value) ? '1' : '';
            $shown = $addon->i18n('' === $default ? 'template_manager_reset_off' : 'template_manager_reset_on');
        } else {
            $options = is_array($setting['options'] ?? null) ? $setting['options'] : [];
            if (in_array($type, ['select', 'colorselect'], true)) {
                // Bei Auswahllisten enthält „default“ die Optionsliste – Standard ist die erste Option,
                // ein Wert außerhalb der Liste (noch nie gespeichert) zeigt ebenfalls die erste Option
                if ([] === $options) {
                    return '';
                }
                $default = (string) array_key_first($options);
                if (!array_key_exists($value, $options)) {
                    $value = $default;
                }
            }
            $shown = (string) ($options[$default] ?? $default);
            if (mb_strlen($shown) > 60) {
                $shown = mb_substr($shown, 0, 58) . ' …';
            }
        }

        return '<div class="tm-reset" data-tm-reset="' . rex_escape($default) . '"' . ($value === $default ? ' hidden' : '') . '>'
            . '<button type="button" class="btn btn-link btn-xs tm-reset__btn"><i class="rex-icon fa-undo" aria-hidden="true"></i> ' . $addon->i18n('template_manager_reset') . '</button>'
            . '<span class="tm-reset__default">' . $addon->i18n('template_manager_default_value') . ': ' . rex_escape($shown) . '</span>'
            . '</div>';
    }

    /**
     * „Alle Farben auf Standard“ für Gruppen mit mindestens zwei Farbfeldern. Setzt nur Farben zurück
     * und speichert nicht; sichtbar, solange eine Farbe abweicht (JS).
     *
     * @param array<int|string, array<string, mixed>> $settings
     */
    public static function renderColorReset(array $settings): string
    {
        $colors = array_filter($settings, static fn (array $s): bool => in_array($s['type'] ?? '', ['color', 'colorselect'], true) && '' !== (string) ($s['default'] ?? ''));
        if (count($colors) < 2) {
            return '';
        }

        return '<div class="tm-color-reset" data-tm-color-reset hidden><button type="button" class="btn btn-default btn-sm">'
            . '<i class="rex-icon fa-undo" aria-hidden="true"></i> ' . rex_addon::get('template_manager')->i18n('template_manager_reset_colors') . '</button></div>';
    }

    /**
     * Cache zurücksetzen (für Tests)
     * 
     * @return void
     */
    public static function reset(): void
    {
        self::$renderers = null;
    }
}
