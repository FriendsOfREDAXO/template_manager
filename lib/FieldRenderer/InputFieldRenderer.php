<?php

namespace FriendsOfRedaxo\TemplateManager\FieldRenderer;

use FriendsOfRedaxo\TemplateManager\AbstractFieldRenderer;

/**
 * Renderer für Standard HTML5 Input-Felder
 * 
 * Unterstützt: text, email, url, tel, number, date, datetime-local, time, color
 */
class InputFieldRenderer extends AbstractFieldRenderer
{
    private const SUPPORTED_TYPES = [
        'text', 'email', 'url', 'tel', 'number', 
        'date', 'datetime-local', 'time', 'color'
    ];
    
    public function supports(string $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }
    
    public function render(array $setting, string $value, string $name, int $clangId): string
    {
        $html = $this->renderFormGroupStart($setting);
        
        $inputType = $setting['type'];
        $extraAttrs = '';
        
        if ($inputType === 'number') {
            $extraAttrs = ' step="any"'; // Erlaubt Dezimalzahlen
        }
        
        if ($inputType === 'color') {
            $html .= $this->renderColor($setting, $value, $name);
        } else {
            $html .= '<input type="' . $inputType . '" class="form-control" name="' . $name . '" value="' . \rex_escape($value) . '"' . $extraAttrs . '>';
        }
        
        $html .= $this->renderFormGroupEnd($setting);
        
        return $html;
    }

    /**
     * Farbwähler mit Hex-Feld und Vorschlägen als Farbfelder (Verhalten: assets/template_manager.js).
     * Ein leeres Farbfeld sendet der Browser als Schwarz – ohne gültigen Wert daher den Standard zeigen.
     */
    private function renderColor(array $setting, string $value, string $name): string
    {
        $isHex = static fn (string $v): bool => 1 === preg_match('/^#[0-9a-f]{6}$/i', $v);
        $default = (string) ($setting['default'] ?? '');
        if (!$isHex($value)) {
            $value = $isHex($default) ? $default : '#000000';
        }
        $value = strtolower($value);
        $label = \rex_escape($setting['label']);

        $html = '<div class="tm-color">';
        $html .= '<input type="color" class="form-control tm-color__input" name="' . $name . '" value="' . $value . '" aria-label="' . $label . '">';
        $html .= '<input type="text" class="form-control tm-color__hex" value="' . $value . '" maxlength="7" spellcheck="false" autocomplete="off" aria-label="' . $label . ' (Hex)">';
        foreach ((array) ($setting['options'] ?? []) as $hex => $presetLabel) {
            $hex = (string) $hex;
            if (!$isHex($hex)) {
                continue;
            }
            $presetLabel = \rex_escape((string) $presetLabel);
            $html .= '<button type="button" class="tm-color__preset" data-tm-color="' . strtolower($hex) . '" style="background:' . $hex . '" title="' . $presetLabel . '" aria-label="' . $presetLabel . '"></button>';
        }

        return $html . '</div>';
    }
}
