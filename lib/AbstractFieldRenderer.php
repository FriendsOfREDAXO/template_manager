<?php

namespace FriendsOfRedaxo\TemplateManager;

use rex_addon;

/**
 * Abstrakte Basisklasse für Field Renderer
 * 
 * Bietet Hilfsmethoden für die Implementierung von Field Renderern
 */
abstract class AbstractFieldRenderer implements FieldRendererInterface
{
    /**
     * Erstellt den öffnenden <div class="form-group"> Tag mit Label und Hilfetext
     *
     * @param array $setting Setting-Array
     * @param bool $withDescription Beschreibung als Hilfetext unter dem Label zeigen (Checkbox nutzt sie als Beschriftung)
     * @return string HTML
     */
    protected function renderFormGroupStart(array $setting, bool $withDescription = true): string
    {
        $html = '<div class="form-group">';
        $html .= '<label class="control-label">' . \rex_escape($setting['label']) . '</label>';

        if ($withDescription && !empty($setting['description'])) {
            $html .= '<p class="help-block tm-help">' . \rex_escape($setting['description']) . '</p>';
        }

        return $html;
    }

    /**
     * Erstellt den schließenden </div> Tag.
     *
     * Der Standardwert steht nicht mehr unter jedem Feld – die Einstellungsseiten zeigen ihn zusammen mit
     * „Standard wiederherstellen“, sobald der Wert abweicht (FieldRendererManager::renderResetControl()).
     *
     * @param array $setting Setting-Array
     * @param bool $showDefault ohne Wirkung, nur noch für die Kompatibilität eigener Renderer
     * @return string HTML
     */
    protected function renderFormGroupEnd(array $setting, bool $showDefault = true): string
    {
        return '</div>';
    }

    /**
     * Erstellt ein <script> Tag mit nonce
     * 
     * @param string $js JavaScript Code (ohne <script> Tags)
     * @return string HTML
     */
    protected function renderScript(string $js): string
    {
        return '<script nonce="' . \rex_response::getNonce() . '">' . $js . '</script>';
    }
    
    /**
     * Prüft ob ein Addon verfügbar ist
     * 
     * @param string $addonName Name des Addons
     * @return bool
     */
    protected function isAddonAvailable(string $addonName): bool
    {
        return \rex_addon::exists($addonName) && \rex_addon::get($addonName)->isAvailable();
    }
    
    /**
     * Rendert eine Fehlermeldung wenn ein Addon nicht verfügbar ist
     * 
     * @param string $addonName Name des Addons
     * @param string $name Feld-Name für hidden input
     * @return string HTML
     */
    protected function renderAddonNotAvailable(string $addonName, string $name): string
    {
        $html = '<p class="text-warning">';
        $html .= '<i class="rex-icon fa-exclamation-triangle"></i> ';
        $html .= 'Das Addon "' . \rex_escape($addonName) . '" ist nicht installiert oder nicht verfügbar.';
        $html .= '</p>';
        $html .= '<input type="hidden" name="' . $name . '" value="">';
        
        return $html;
    }
}
