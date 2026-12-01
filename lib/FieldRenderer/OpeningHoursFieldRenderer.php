<?php

namespace FriendsOfRedaxo\TemplateManager\FieldRenderer;

use FriendsOfRedaxo\TemplateManager\AbstractFieldRenderer;
use FriendsOfRedaxo\TemplateManager\OpeningHoursHelper;

/**
 * Renderer für strukturierte Öffnungszeiten
 * 
 * Features:
 * - Reguläre Öffnungszeiten pro Wochentag
 * - Mehrere Zeitfenster pro Tag (z.B. für Mittagspausen)
 * - 24h geöffnet / Geschlossen Optionen
 * - Sonderöffnungszeiten für Feiertage, einzelne Tage und Zeiträume (z. B. Betriebsferien)
 * - Zeiten kopieren (auf andere Tage übertragen)
 * - Live-Vorschau
 * 
 * Format: JSON mit regular (Wochentage) und special (Sonderzeiten)
 * 
 * Beispiel: tm_opening_hours: opening_hours|Öffnungszeiten||Geschäftszeiten inkl. Feiertage
 */
class OpeningHoursFieldRenderer extends AbstractFieldRenderer
{
    private static int $instanceCounter = 0;
    
    /**
     * Wochentage mit deutschen Labels
     */
    private const WEEKDAYS = [
        'monday' => 'Montag',
        'tuesday' => 'Dienstag',
        'wednesday' => 'Mittwoch',
        'thursday' => 'Donnerstag',
        'friday' => 'Freitag',
        'saturday' => 'Samstag',
        'sunday' => 'Sonntag',
    ];
    
    /**
     * Vordefinierte Feiertage (Deutschland)
     */
    private const HOLIDAYS = [
        'neujahr' => ['name' => 'Neujahr', 'date' => '01-01'],
        'karfreitag' => ['name' => 'Karfreitag', 'date' => 'easter-2'],
        'ostersonntag' => ['name' => 'Ostersonntag', 'date' => 'easter'],
        'ostermontag' => ['name' => 'Ostermontag', 'date' => 'easter+1'],
        'tag_der_arbeit' => ['name' => 'Tag der Arbeit', 'date' => '05-01'],
        'christi_himmelfahrt' => ['name' => 'Christi Himmelfahrt', 'date' => 'easter+39'],
        'pfingstsonntag' => ['name' => 'Pfingstsonntag', 'date' => 'easter+49'],
        'pfingstmontag' => ['name' => 'Pfingstmontag', 'date' => 'easter+50'],
        'fronleichnam' => ['name' => 'Fronleichnam', 'date' => 'easter+60'],
        'tag_der_einheit' => ['name' => 'Tag der Deutschen Einheit', 'date' => '10-03'],
        'allerheiligen' => ['name' => 'Allerheiligen', 'date' => '11-01'],
        'heiligabend' => ['name' => 'Heiligabend', 'date' => '12-24'],
        'weihnachten_1' => ['name' => '1. Weihnachtstag', 'date' => '12-25'],
        'weihnachten_2' => ['name' => '2. Weihnachtstag', 'date' => '12-26'],
        'silvester' => ['name' => 'Silvester', 'date' => '12-31'],
    ];
    
    public function supports(string $type): bool
    {
        return $type === 'opening_hours';
    }
    
    /**
     * @param array<string, mixed> $setting
     */
    public function render(array $setting, string $value, string $name, int $clangId): string
    {
        self::$instanceCounter++;
        $instanceId = 'opening-hours-' . self::$instanceCounter;
        
        // JSON dekodieren oder Standardstruktur
        $data = $this->parseValue($value);
        
        $html = '<div class="form-group">';
        $html .= '<label class="control-label">' . \rex_escape($setting['label']) . '</label>';
        
        if (!empty($setting['description'])) {
            $html .= '<p class="help-block">' . nl2br(\rex_escape($setting['description'])) . '</p>';
        }
        
        // Container
        $html .= '<div class="opening-hours-container" id="' . $instanceId . '" data-name="' . \rex_escape($name) . '">';
        
        // Hidden Input für JSON-Wert
        $html .= '<input type="hidden" name="' . \rex_escape($name) . '" class="opening-hours-value" value="' . \rex_escape($value) . '">';
        
        // Tabs für Regular / Special
        $html .= '<ul class="nav nav-tabs" role="tablist">';
        $html .= '<li role="presentation" class="active"><a href="#' . $instanceId . '-regular" aria-controls="regular" role="tab" data-toggle="tab"><i class="rex-icon fa-clock-o"></i> Reguläre Zeiten</a></li>';
        $html .= '<li role="presentation"><a href="#' . $instanceId . '-special" aria-controls="special" role="tab" data-toggle="tab"><i class="rex-icon fa-calendar"></i> Sonderzeiten / Feiertage</a></li>';
        $html .= '<li role="presentation"><a href="#' . $instanceId . '-preview" aria-controls="preview" role="tab" data-toggle="tab"><i class="rex-icon fa-eye"></i> Vorschau</a></li>';
        $html .= '</ul>';
        
        $html .= '<div class="tab-content oh-tab-content">';
        
        // Tab: Reguläre Zeiten
        $html .= '<div role="tabpanel" class="tab-pane active" id="' . $instanceId . '-regular">';
        $html .= $this->renderRegularHours($data['regular'] ?? []);
        
        // Hinweis-Textfeld
        $html .= '<div class="opening-hours-note" style="margin-top: 20px; padding-top: 15px; border-top: 1px solid var(--oh-border-light);">';
        $html .= '<label style="font-weight: 600; margin-bottom: 5px; display: block;"><i class="rex-icon fa-info-circle"></i> Zusätzlicher Hinweis</label>';
        $html .= '<input type="text" class="form-control opening-hours-note-input" placeholder="z.B. Weitere Termine nach Absprache, Mittagspause von 12-13 Uhr..." value="' . \rex_escape($data['note'] ?? '') . '" style="max-width: 500px;">';
        $html .= '<p class="help-block" style="margin-top: 5px; font-size: 12px;">Optionaler Freitext, der unter den Öffnungszeiten angezeigt wird.</p>';
        $html .= '</div>';
        
        $html .= '</div>';
        
        // Tab: Sonderzeiten
        $html .= '<div role="tabpanel" class="tab-pane" id="' . $instanceId . '-special">';
        $html .= $this->renderSpecialHours($data['special'] ?? []);
        $html .= '</div>';
        
        // Tab: Vorschau
        $html .= '<div role="tabpanel" class="tab-pane" id="' . $instanceId . '-preview">';
        $html .= '<div class="opening-hours-preview"></div>';
        $html .= '</div>';
        
        $html .= '</div>'; // .tab-content
        $html .= '</div>'; // .opening-hours-container
        $html .= '</div>'; // .form-group
        
        // CSS und JavaScript nur einmal einbinden
        if (self::$instanceCounter === 1) {
            $html .= $this->getStyles();
            $html .= $this->getScript();
        }
        
        return $html;
    }
    
    /**
     * Wert parsen oder Standardstruktur zurückgeben
     * @return array<string, mixed>
     */
    private function parseValue(string $value): array
    {
        if (!empty($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                // Auto-Repair: Feiertage reparieren, die fälschlicherweise holiday: false haben
                $decoded = $this->repairHolidayFlags($decoded);
                return $decoded;
            }
        }
        
        // Standardstruktur
        return [
            'regular' => [
                'monday' => ['status' => 'open', 'times' => [['open' => '09:00', 'close' => '17:00']]],
                'tuesday' => ['status' => 'open', 'times' => [['open' => '09:00', 'close' => '17:00']]],
                'wednesday' => ['status' => 'open', 'times' => [['open' => '09:00', 'close' => '17:00']]],
                'thursday' => ['status' => 'open', 'times' => [['open' => '09:00', 'close' => '17:00']]],
                'friday' => ['status' => 'open', 'times' => [['open' => '09:00', 'close' => '17:00']]],
                'saturday' => ['status' => 'closed', 'times' => []],
                'sunday' => ['status' => 'closed', 'times' => []],
            ],
            'special' => [],
        ];
    }
    
    /**
     * Repariert Feiertage, die fälschlicherweise holiday: false haben
     * Erkennt Easter-Format (easter+X, easter-X), MM-DD Format und Namen bekannter Feiertage
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function repairHolidayFlags(array $data): array
    {
        if (!isset($data['special']) || !is_array($data['special'])) {
            return $data;
        }
        
        // Index: Name => korrektes Datum
        $holidayNameToDate = [];
        $knownHolidayDates = [];
        foreach (self::HOLIDAYS as $holiday) {
            $holidayNameToDate[$holiday['name']] = $holiday['date'];
            $knownHolidayDates[$holiday['date']] = true;
        }
        
        foreach ($data['special'] as $index => $entry) {
            $date = $entry['date'] ?? '';
            $name = $entry['name'] ?? '';

            // Zeiträume sind nie vordefinierte Feiertage
            if ('' !== (string) ($entry['date_end'] ?? '')) {
                continue;
            }
            
            // Prüfe anhand des Namens ob es ein bekannter Feiertag ist
            if (isset($holidayNameToDate[$name])) {
                // Korrektes Datum wiederherstellen falls es ein konkretes Datum ist (YYYY-MM-DD)
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    $data['special'][$index]['date'] = $holidayNameToDate[$name];
                }
                $data['special'][$index]['holiday'] = true;
                continue;
            }
            
            // Überspringe wenn bereits als Feiertag markiert
            if (!empty($entry['holiday'])) {
                continue;
            }
            
            // Prüfe auf Easter-Format (easter+X oder easter-X)
            if (preg_match('/^easter[+-]\d+$/', $date)) {
                $data['special'][$index]['holiday'] = true;
                continue;
            }
            
            // Prüfe auf MM-DD Format (z.B. 12-25, 10-03)
            if (preg_match('/^\d{2}-\d{2}$/', $date) && isset($knownHolidayDates[$date])) {
                $data['special'][$index]['holiday'] = true;
                continue;
            }
        }
        
        return $data;
    }
    
    /**
     * Reguläre Öffnungszeiten rendern
     * @param array<string, array<string, mixed>> $regular
     */
    private function renderRegularHours(array $regular): string
    {
        $html = '<div class="opening-hours-regular">';
        
        // Schnellaktionen
        $html .= '<div class="oh-quick-actions">';
        $html .= '<div class="oh-quick-actions-inner">';
        $html .= '<span style="margin-right: 10px;"><strong>Schnellaktionen:</strong></span>';
        $html .= '<button type="button" class="btn btn-xs btn-default oh-copy-to-all" title="Montag auf alle Werktage kopieren"><i class="rex-icon fa-copy"></i> Mo → Werktage</button> ';
        $html .= '<button type="button" class="btn btn-xs btn-default oh-set-all-closed" title="Alle Tage als geschlossen markieren"><i class="rex-icon fa-ban"></i> Alle geschlossen</button> ';
        $html .= '<button type="button" class="btn btn-xs btn-default oh-reset-default" title="Auf Standardzeiten zurücksetzen"><i class="rex-icon fa-refresh"></i> Zurücksetzen</button>';
        $html .= '</div></div>';
        
        // Wochentage
        foreach (self::WEEKDAYS as $day => $label) {
            $dayData = $regular[$day] ?? ['status' => 'closed', 'times' => []];
            $html .= $this->renderDayRow($day, $label, $dayData);
        }
        
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Einzelnen Wochentag rendern
     * @param array<string, mixed> $dayData
     */
    private function renderDayRow(string $day, string $label, array $dayData): string
    {
        $status = $dayData['status'] ?? 'closed';
        $times = $dayData['times'] ?? [];
        
        $borderColor = $status === 'closed' ? '#d9534f' : ($status === '24h' ? '#5cb85c' : '#5bc0de');
        $html = '<div class="oh-day-row" data-day="' . $day . '" style="display: flex; align-items: flex-start; padding: 10px; margin-bottom: 5px; border-radius: 4px; border-left: 3px solid ' . $borderColor . ';">';
        
        // Tag-Label
        $html .= '<div class="oh-day-label" style="width: 100px; font-weight: 600; padding-top: 5px;">' . $label . '</div>';
        
        // Status-Auswahl
        $html .= '<div class="oh-day-status" style="width: 150px;">';
        $html .= '<select class="form-control input-sm oh-status-select">';
        $html .= '<option value="open"' . ($status === 'open' ? ' selected' : '') . '>Geöffnet</option>';
        $html .= '<option value="closed"' . ($status === 'closed' ? ' selected' : '') . '>Geschlossen</option>';
        $html .= '<option value="24h"' . ($status === '24h' ? ' selected' : '') . '>24h geöffnet</option>';
        $html .= '</select>';
        $html .= '</div>';
        
        // Zeitfenster
        $html .= '<div class="oh-day-times" style="flex: 1; margin-left: 15px;' . ($status !== 'open' ? ' display: none;' : '') . '">';
        
        if (empty($times)) {
            $times = [['open' => '09:00', 'close' => '17:00']];
        }
        
        foreach ($times as $index => $time) {
            $html .= $this->renderTimeSlot($index, $time, count($times) > 1);
        }
        
        // Button zum Hinzufügen weiterer Zeitfenster
        $html .= '<button type="button" class="btn btn-xs btn-success oh-add-time" style="margin-top: 5px;" title="Weiteres Zeitfenster (z.B. nach Mittagspause)">';
        $html .= '<i class="rex-icon fa-plus"></i> Zeitfenster';
        $html .= '</button>';
        
        $html .= '</div>';
        
        // Kopier-Button
        $html .= '<div class="oh-day-actions" style="margin-left: 10px;">';
        $html .= '<div class="btn-group">';
        $html .= '<button type="button" class="btn btn-xs btn-default dropdown-toggle" data-toggle="dropdown" title="Kopieren auf...">';
        $html .= '<i class="rex-icon fa-copy"></i> <span class="caret"></span>';
        $html .= '</button>';
        $html .= '<ul class="dropdown-menu dropdown-menu-right oh-copy-menu">';
        foreach (self::WEEKDAYS as $targetDay => $targetLabel) {
            if ($targetDay !== $day) {
                $html .= '<li><a href="#" data-target="' . $targetDay . '">' . $targetLabel . '</a></li>';
            }
        }
        $html .= '<li class="divider"></li>';
        $html .= '<li><a href="#" data-target="weekdays">Alle Werktage (Mo-Fr)</a></li>';
        $html .= '<li><a href="#" data-target="weekend">Wochenende (Sa-So)</a></li>';
        $html .= '<li><a href="#" data-target="all">Alle Tage</a></li>';
        $html .= '</ul>';
        $html .= '</div>';
        $html .= '</div>';
        
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Einzelnes Zeitfenster rendern
     * @param array<string, string> $time
     */
    private function renderTimeSlot(int $index, array $time, bool $showRemove = false): string
    {
        $open = $time['open'] ?? '09:00';
        $close = $time['close'] ?? '17:00';
        
        $html = '<div class="oh-time-slot" style="display: flex; align-items: center; gap: 8px; margin-bottom: 5px;">';
        $html .= '<input type="time" class="form-control input-sm oh-time-open" value="' . \rex_escape($open) . '" style="width: 110px;">';
        $html .= '<span class="oh-time-separator">–</span>';
        $html .= '<input type="time" class="form-control input-sm oh-time-close" value="' . \rex_escape($close) . '" style="width: 110px;">';
        
        if ($showRemove || $index > 0) {
            $html .= '<button type="button" class="btn btn-xs btn-danger oh-remove-time" title="Zeitfenster entfernen">';
            $html .= '<i class="rex-icon fa-trash"></i>';
            $html .= '</button>';
        }
        
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Sonderöffnungszeiten rendern
     * @param array<int, array<string, mixed>> $special
     */
    private function renderSpecialHours(array $special): string
    {
        $html = '<div class="opening-hours-special">';
        
        // Info
        $html .= '<div class="alert alert-info" style="margin-bottom: 15px;">';
        $html .= '<i class="rex-icon fa-info-circle"></i> ';
        $html .= 'Hier können Sie abweichende Öffnungszeiten für Feiertage, einzelne Tage oder ganze Zeiträume (z. B. Betriebsferien) festlegen. Diese überschreiben die regulären Zeiten. Ein einzelner Tag hat Vorrang vor einem Zeitraum.';
        $html .= '</div>';
        
        // Schnell-Hinzufügen für Feiertage
        $html .= '<div class="oh-holiday-presets">';
        $html .= '<div class="oh-holiday-presets-inner">';
        $html .= '<label style="display: block; margin-bottom: 8px;"><strong>Feiertag hinzufügen:</strong></label>';
        $html .= '<div style="display: flex; gap: 10px; flex-wrap: wrap;">';
        $html .= '<select class="form-control input-sm oh-holiday-select" style="width: 200px;">';
        $html .= '<option value="">-- Feiertag wählen --</option>';
        foreach (self::HOLIDAYS as $key => $holiday) {
            $html .= '<option value="' . $key . '">' . \rex_escape($holiday['name']) . '</option>';
        }
        $html .= '</select>';
        $html .= '<select class="form-control input-sm oh-holiday-status" style="width: 150px;">';
        $html .= '<option value="closed">Geschlossen</option>';
        $html .= '<option value="open">Geöffnet</option>';
        $html .= '</select>';
        $html .= '<button type="button" class="btn btn-sm btn-primary oh-add-holiday"><i class="rex-icon fa-plus"></i> Hinzufügen</button>';
        $html .= '</div>';
        $html .= '</div></div>';
        
        // Chronologisch: laufende und kommende zuerst (wiederkehrende Feiertage mit ihrem nächsten Termin),
        // vergangene einmalige Einträge ans Ende – markiert und mit einem Klick zu entfernen
        $resolver = new OpeningHoursHelper(json_encode(['regular' => [], 'special' => array_values($special)]) ?: null);
        $sorted = [];
        foreach (array_values($special) as $index => $entry) {
            $occ = is_array($entry) ? $resolver->resolveOccurrence($entry) : null;
            $sorted[] = ['entry' => $entry, 'past' => (bool) ($occ['is_past'] ?? false), 'key' => ($occ['is_past'] ?? false ? '1' : '0') . ($occ['start'] ?? '9999') . sprintf('%05d', $index)];
        }
        usort($sorted, static fn ($a, $b) => strcmp($a['key'], $b['key']));
        $pastCount = count(array_filter($sorted, static fn ($i) => $i['past']));

        // Manuell hinzufügen
        $html .= '<div class="oh-special-actions">';
        $html .= '<button type="button" class="btn btn-sm btn-success oh-add-special"><i class="rex-icon fa-plus"></i> Einzelnen Tag hinzufügen</button> ';
        $html .= '<button type="button" class="btn btn-sm btn-success oh-add-special-range"><i class="rex-icon fa-calendar-plus-o"></i> Zeitraum hinzufügen</button>';
        $html .= '<button type="button" class="btn btn-sm btn-default oh-remove-past"' . (0 === $pastCount ? ' hidden' : '') . ' title="Einmalige Einträge, deren Datum vorbei ist – wiederkehrende Feiertage bleiben"><i class="rex-icon fa-eraser"></i> Vergangene entfernen (<span class="oh-past-count">' . $pastCount . '</span>)</button>';
        $html .= '</div>';
        
        // Liste der Sonderzeiten
        $html .= '<div class="oh-special-list">';
        
        foreach ($sorted as $index => $item) {
            $html .= $this->renderSpecialEntry($index, (array) $item['entry'], $item['past']);
        }
        
        $html .= '</div>';
        
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Einzelnen Sonderzeiten-Eintrag rendern
     * @param array<string, mixed> $entry
     */
    private function renderSpecialEntry(int $index, array $entry, bool $past = false): string
    {
        $date = $entry['date'] ?? '';
        $name = $entry['name'] ?? '';
        $status = $entry['status'] ?? 'closed';
        $times = $entry['times'] ?? [];
        $isHoliday = $entry['holiday'] ?? false;
        $dateEnd = $isHoliday ? '' : (string) ($entry['date_end'] ?? '');
        $yearly = !$isHoliday && 1 === preg_match('/^\d{2}-\d{2}$/', (string) $date);
        if ($yearly && null !== ($occ = (new OpeningHoursHelper(null))->resolveOccurrence($entry))) {
            // Datumsfelder zeigen das nächste Vorkommen, gespeichert werden Tag und Monat
            $dateEnd = $occ['end'] !== $occ['start'] ? $occ['end'] : '';
            $date = $occ['start'];
        }
        
        $html = '<div class="oh-special-entry panel panel-default' . ($past ? ' oh-special-entry--past' : '') . '" data-index="' . $index . '"' . ($isHoliday ? ' data-holiday="true"' : '') . '>';
        $html .= '<div class="panel-body" style="display: flex; align-items: flex-start; gap: 10px; flex-wrap: wrap;">';
        
        // Datum
        $html .= '<div style="flex: 0 0 140px;">';
        if ($isHoliday) {
            $html .= '<input type="text" class="form-control input-sm oh-special-date oh-readonly-input" value="' . \rex_escape($date) . '" readonly>';
            $html .= '<small class="text-muted">' . (str_starts_with((string) $date, 'easter') ? 'Beweglich' : 'jedes Jahr') . '</small>';
        } else {
            $html .= '<input type="date" class="form-control input-sm oh-special-date" value="' . \rex_escape($date) . '" aria-label="Datum (von)">';
            $html .= '<small class="text-muted">' . ('' !== $dateEnd ? 'von' : 'Datum') . '</small>';
            $html .= '<label class="oh-yearly"><input type="checkbox" class="oh-special-yearly"' . ($yearly ? ' checked' : '') . '> jedes Jahr</label>';
        }
        $html .= '</div>';
        
        // Ende des Zeitraums (optional, nur bei festen Daten)
        if (!$isHoliday) {
            $html .= '<div class="oh-special-end-wrap" style="flex: 0 0 140px;">';
            $html .= '<input type="date" class="form-control input-sm oh-special-date-end" value="' . \rex_escape($dateEnd) . '" min="' . \rex_escape($date) . '" aria-label="bis (optional)">';
            $html .= '<small class="text-muted">bis (optional)</small>';
            $html .= '</div>';
        }
        
        // Name/Bezeichnung – erscheint auf der Website als Grund („Jetzt geschlossen · Betriebsferien“)
        $html .= '<div style="flex: 0 0 180px;">';
        $html .= '<input type="text" class="form-control input-sm oh-special-name" value="' . \rex_escape($name) . '" placeholder="Bezeichnung, z. B. Betriebsferien">';
        $html .= '<small class="text-muted oh-past-badge"' . ($past ? '' : ' hidden') . '><i class="rex-icon fa-history"></i> vorbei</small>';
        $html .= '</div>';
        
        // Status
        $html .= '<div style="flex: 0 0 130px;">';
        $html .= '<select class="form-control input-sm oh-special-status">';
        $html .= '<option value="open"' . ($status === 'open' ? ' selected' : '') . '>Geöffnet</option>';
        $html .= '<option value="closed"' . ($status === 'closed' ? ' selected' : '') . '>Geschlossen</option>';
        $html .= '</select>';
        $html .= '</div>';
        
        // Zeiten (nur wenn geöffnet)
        $html .= '<div class="oh-special-times" style="flex: 1;' . ($status !== 'open' ? ' display: none;' : '') . '">';
        
        if (empty($times)) {
            $times = [['open' => '09:00', 'close' => '14:00']];
        }
        
        foreach ($times as $timeIndex => $time) {
            $html .= $this->renderTimeSlot($timeIndex, $time, count($times) > 1);
        }
        
        $html .= '<button type="button" class="btn btn-xs btn-success oh-add-special-time" style="margin-top: 3px;">';
        $html .= '<i class="rex-icon fa-plus"></i>';
        $html .= '</button>';
        
        $html .= '</div>';
        
        // Löschen
        $html .= '<div>';
        $html .= '<button type="button" class="btn btn-xs btn-danger oh-remove-special" title="Entfernen">';
        $html .= '<i class="rex-icon fa-trash"></i>';
        $html .= '</button>';
        $html .= '</div>';
        
        $html .= '</div>';
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * CSS-Styles
     */
    private function getStyles(): string
    {
        return '
<style>
/* CSS-Variablen: Light Mode (Standard) */
.opening-hours-container {
    --oh-bg: #fafafa;
    --oh-bg-hover: #f0f0f0;
    --oh-bg-section: #f5f5f5;
    --oh-border: #ddd;
    --oh-border-light: #eee;
    --oh-text-muted: #666;
    --oh-today-bg: #f0f7ff;
    --oh-preview-border: #eee;
    --oh-readonly-bg: #f5f5f5;
    --oh-tab-border: #ddd;
}

/* Dark Mode explizit */
body.rex-theme-dark .opening-hours-container {
    --oh-bg: #2a2a2a;
    --oh-bg-hover: #333;
    --oh-bg-section: #1e1e1e;
    --oh-border: #444;
    --oh-border-light: #3a3a3a;
    --oh-text-muted: #aaa;
    --oh-today-bg: #1a2a3a;
    --oh-preview-border: #3a3a3a;
    --oh-readonly-bg: #1e1e1e;
    --oh-tab-border: #444;
}

/* Auto Dark Mode */
@media (prefers-color-scheme: dark) {
    body.rex-has-theme:not(.rex-theme-light) .opening-hours-container {
        --oh-bg: #2a2a2a;
        --oh-bg-hover: #333;
        --oh-bg-section: #1e1e1e;
        --oh-border: #444;
        --oh-border-light: #3a3a3a;
        --oh-text-muted: #aaa;
        --oh-today-bg: #1a2a3a;
        --oh-preview-border: #3a3a3a;
        --oh-readonly-bg: #1e1e1e;
        --oh-tab-border: #444;
    }
}

.opening-hours-container {
    max-width: 100%;
}

.opening-hours-container .nav-tabs {
    margin-bottom: 0;
    border-bottom-color: var(--oh-tab-border);
}

.oh-day-row {
    transition: border-color 0.3s ease, background 0.3s ease;
    background: var(--oh-bg);
}

.oh-day-row:hover {
    background: var(--oh-bg-hover) !important;
}

.oh-quick-actions-inner {
    background: var(--oh-bg-section);
    border-radius: 4px;
    padding: 10px;
    margin-bottom: 15px;
}

.oh-yearly { display: block; margin: 4px 0 0; font-weight: 400; font-size: 12px; white-space: nowrap; }
.oh-yearly input { margin: 0 3px 0 0; vertical-align: -1px; }

.oh-holiday-presets-inner {
    background: var(--oh-bg-section);
    border-radius: 4px;
    padding: 10px;
    margin-bottom: 15px;
}

.oh-time-slot input[type="time"] {
    font-family: monospace;
}

.oh-time-separator {
    color: var(--oh-text-muted);
}

.oh-tab-content {
    border: 1px solid var(--oh-border);
    border-top: none;
    border-radius: 0 0 4px 4px;
    padding: 15px;
}

.oh-special-entry {
    margin-bottom: 10px;
}

.oh-special-entry:last-child {
    margin-bottom: 0;
}

.oh-readonly-input {
    background: var(--oh-readonly-bg) !important;
}

/* Sonderzeiten: Aktionen, vergangene Einträge */
.oh-special-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 15px; }
.oh-special-actions .oh-remove-past { margin-left: auto; }
.oh-special-actions [hidden], .oh-past-badge[hidden] { display: none !important; }
.oh-special-entry--past { opacity: .6; }
.oh-special-entry--past:hover, .oh-special-entry--past:focus-within { opacity: 1; }
.oh-past-badge { display: block; margin-top: 3px; }

/* Vorschau: Woche zu einem Datum */
.oh-pv-controls { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 4px 0 12px; }
.oh-pv-controls label { margin: 0 4px 0 0; font-weight: 600; }
.oh-pv-controls .oh-pv-date { width: auto; }
.oh-pv-status { margin: 0 0 10px; }
.oh-preview-table .oh-pv-special td { background: rgba(240, 173, 78, .12); }
.oh-preview-table .oh-pv-reason { font-size: 12px; opacity: .85; }
.oh-preview-table .oh-pv-date-cell { white-space: nowrap; opacity: .75; }

/* Vorschau-Styles */
.oh-preview-table {
    width: 100%;
    border-collapse: collapse;
}

.oh-preview-table th,
.oh-preview-table td {
    padding: 8px 12px;
    text-align: left;
    border-bottom: 1px solid var(--oh-border-light);
}

.oh-preview-table tr:last-child td {
    border-bottom: none;
}

.oh-preview-table .oh-closed {
    color: #d9534f;
}

.oh-preview-table .oh-24h {
    color: #5cb85c;
    font-weight: 600;
}

.oh-preview-table .oh-today {
    background: var(--oh-today-bg);
    font-weight: 600;
}

.oh-preview-special {
    margin-top: 20px;
    padding-top: 15px;
    border-top: 2px solid var(--oh-preview-border);
}

@media (max-width: 768px) {
    .oh-day-row {
        flex-wrap: wrap;
    }
    
    .oh-day-label {
        width: 100% !important;
        margin-bottom: 8px;
    }
    
    .oh-day-status {
        width: 100% !important;
        margin-bottom: 8px;
    }
    
    .oh-day-times {
        width: 100%;
        margin-left: 0 !important;
    }
}
</style>';
    }
    
    /**
     * JavaScript
     */
    private function getScript(): string
    {
        $holidaysJson = json_encode(self::HOLIDAYS);
        $weekdaysJson = json_encode(self::WEEKDAYS);
        $nonce = \rex_response::getNonce();
        
        return '<script nonce="' . $nonce . '">
(function() {
    const HOLIDAYS = ' . $holidaysJson . ';
    const WEEKDAYS = ' . $weekdaysJson . ';
    const WEEKDAY_KEYS = Object.keys(WEEKDAYS);
    
    // Container initialisieren – erst wenn alle Felder im DOM sind (das Skript steht hinter dem ersten Feld),
    // jedes Feld nur einmal; auch für nachgeladene Inhalte (rex:ready, z. B. Einstellungen im Fenster)
    function initAll(root) {
        (root || document).querySelectorAll(".opening-hours-container:not([data-oh-ready])").forEach(function (container) {
            container.dataset.ohReady = "1";
            initContainer(container);
        });
    }
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", function () { initAll(); });
    } else {
        initAll();
    }
    if (window.jQuery) {
        window.jQuery(document).on("rex:ready", function (e, container) { initAll(container && container[0] ? container[0] : document); });
    }
    
    function initContainer(container) {
        const valueInput = container.querySelector(".opening-hours-value");
        
        // Event-Delegation für alle Aktionen
        container.addEventListener("change", handleChange);
        container.addEventListener("click", handleClick);
        container.addEventListener("input", debounce(updateValue, 300));
        
        function handleChange(e) {
            const target = e.target;

            if (target.classList.contains("oh-pv-date")) {
                updatePreview();
                return;
            }
            
            // Status-Änderung bei Wochentag
            if (target.classList.contains("oh-status-select")) {
                const row = target.closest(".oh-day-row");
                const timesDiv = row.querySelector(".oh-day-times");
                const status = target.value;
                
                // Zeiten ein-/ausblenden
                timesDiv.style.display = (status === "open") ? "" : "none";
                
                // Rahmenfarbe aktualisieren
                const colors = { closed: "#d9534f", "24h": "#5cb85c", open: "#5bc0de" };
                row.style.borderLeftColor = colors[status] || "#5bc0de";
                
                updateValue();
            }
            
            // Datum geändert: Ende darf nicht vor dem Start liegen
            if (target.classList.contains("oh-special-date") || target.classList.contains("oh-special-date-end")) {
                const entry = target.closest(".oh-special-entry");
                const startInput = entry.querySelector(".oh-special-date");
                const endInput = entry.querySelector(".oh-special-date-end");
                if (endInput) {
                    endInput.min = startInput.value;
                    if (endInput.value && startInput.value && endInput.value < startInput.value) {
                        endInput.value = startInput.value;
                    }
                    const label = startInput.parentNode.querySelector("small");
                    if (label) label.textContent = (endInput.value && endInput.value !== startInput.value) ? "von" : "Datum";
                }
                updateValue();
            }

            if (target.classList.contains("oh-special-yearly")) updateValue();

            // Status-Änderung bei Sonderzeit
            if (target.classList.contains("oh-special-status")) {
                const entry = target.closest(".oh-special-entry");
                const timesDiv = entry.querySelector(".oh-special-times");
                timesDiv.style.display = (target.value === "open") ? "" : "none";
                updateValue();
            }
        }
        
        function handleClick(e) {
            const target = e.target.closest("button, a");
            if (!target) return;

            // Vorschau: Woche vor/zurück/heute
            if (target.classList.contains("oh-pv-step")) {
                e.preventDefault();
                const input = container.querySelector(".oh-pv-date");
                const step = parseInt(target.dataset.step, 10) || 0;
                const d = step === 0 || !input.value ? new Date() : new Date(input.value + "T12:00:00");
                d.setDate(d.getDate() + step);
                input.value = iso(d);
                updatePreview();
                return;
            }

            // Vergangene einmalige Sonderzeiten entfernen
            if (target.classList.contains("oh-remove-past")) {
                e.preventDefault();
                const past = container.querySelectorAll(".oh-special-entry--past");
                if (!past.length || !window.confirm(past.length + (past.length === 1 ? " vergangener Eintrag wird" : " vergangene Einträge werden") + " entfernt. Wiederkehrende Feiertage bleiben. Wirksam nach dem Speichern.")) return;
                past.forEach(el => el.remove());
                updateValue();
                return;
            }
            
            // Zeitfenster hinzufügen
            if (target.classList.contains("oh-add-time")) {
                e.preventDefault();
                const timesDiv = target.closest(".oh-day-times");
                const slot = createTimeSlot("09:00", "17:00", true);
                timesDiv.insertBefore(slot, target);
                updateValue();
            }
            
            // Zeitfenster entfernen
            if (target.classList.contains("oh-remove-time")) {
                e.preventDefault();
                const slot = target.closest(".oh-time-slot");
                slot.remove();
                updateValue();
            }
            
            // Kopieren-Menü
            if (target.closest(".oh-copy-menu")) {
                e.preventDefault();
                const link = target.closest("a");
                if (!link) return;
                
                const sourceRow = target.closest(".oh-day-row");
                const targetDays = link.dataset.target;
                copyDayTo(sourceRow, targetDays);
            }
            
            // Schnellaktion: Mo → Werktage
            if (target.classList.contains("oh-copy-to-all")) {
                e.preventDefault();
                const mondayRow = container.querySelector(".oh-day-row[data-day=\"monday\"]");
                copyDayTo(mondayRow, "weekdays");
            }
            
            // Schnellaktion: Alle geschlossen
            if (target.classList.contains("oh-set-all-closed")) {
                e.preventDefault();
                container.querySelectorAll(".oh-day-row").forEach(row => {
                    row.querySelector(".oh-status-select").value = "closed";
                    row.querySelector(".oh-day-times").style.display = "none";
                    row.style.borderLeftColor = "#d9534f";
                });
                updateValue();
            }
            
            // Schnellaktion: Zurücksetzen
            if (target.classList.contains("oh-reset-default")) {
                e.preventDefault();
                if (!confirm("Alle Zeiten auf Standard zurücksetzen?")) return;
                
                container.querySelectorAll(".oh-day-row").forEach(row => {
                    const day = row.dataset.day;
                    const isWeekend = (day === "saturday" || day === "sunday");
                    const status = isWeekend ? "closed" : "open";
                    
                    row.querySelector(".oh-status-select").value = status;
                    const timesDiv = row.querySelector(".oh-day-times");
                    timesDiv.style.display = isWeekend ? "none" : "";
                    row.style.borderLeftColor = isWeekend ? "#d9534f" : "#5bc0de";
                    
                    // Zeiten zurücksetzen
                    timesDiv.querySelectorAll(".oh-time-slot").forEach((slot, i) => {
                        if (i === 0) {
                            slot.querySelector(".oh-time-open").value = "09:00";
                            slot.querySelector(".oh-time-close").value = "17:00";
                        } else {
                            slot.remove();
                        }
                    });
                });
                updateValue();
            }
            
            // Feiertag hinzufügen
            if (target.classList.contains("oh-add-holiday")) {
                e.preventDefault();
                const select = container.querySelector(".oh-holiday-select");
                const statusSelect = container.querySelector(".oh-holiday-status");
                const holidayKey = select.value;
                
                if (!holidayKey) {
                    alert("Bitte einen Feiertag auswählen.");
                    return;
                }
                
                const holiday = HOLIDAYS[holidayKey];
                const list = container.querySelector(".oh-special-list");
                const index = list.children.length;
                
                const entry = createSpecialEntry(index, {
                    date: holiday.date,
                    name: holiday.name,
                    status: statusSelect.value,
                    times: [{ open: "09:00", close: "14:00" }],
                    holiday: true
                });
                
                list.appendChild(entry);
                select.value = "";
                updateValue();
            }
            
            // Individuelles Datum hinzufügen
            if (target.classList.contains("oh-add-special")) {
                e.preventDefault();
                const list = container.querySelector(".oh-special-list");
                const index = list.children.length;
                const today = new Date().toISOString().split("T")[0];
                
                const entry = createSpecialEntry(index, {
                    date: today,
                    name: "",
                    status: "closed",
                    times: [{ open: "09:00", close: "14:00" }],
                    holiday: false
                });
                
                list.appendChild(entry);
                updateValue();
            }

            // Zeitraum hinzufügen (z. B. Betriebsferien)
            if (target.classList.contains("oh-add-special-range")) {
                e.preventDefault();
                const list = container.querySelector(".oh-special-list");
                const start = new Date();
                const end = new Date(start.getTime() + 6 * 86400000);
                const iso = d => d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");

                const entry = createSpecialEntry(list.children.length, {
                    date: iso(start),
                    date_end: iso(end),
                    range: true,
                    name: "",
                    status: "closed",
                    times: [{ open: "09:00", close: "14:00" }],
                    holiday: false
                });

                list.appendChild(entry);
                entry.querySelector(".oh-special-date").focus();
                updateValue();
            }

            // Sonderzeit entfernen
            if (target.classList.contains("oh-remove-special")) {
                e.preventDefault();
                target.closest(".oh-special-entry").remove();
                updateValue();
            }
            
            // Zeitfenster bei Sonderzeit hinzufügen
            if (target.classList.contains("oh-add-special-time")) {
                e.preventDefault();
                const timesDiv = target.closest(".oh-special-times");
                const slot = createTimeSlot("09:00", "17:00", true);
                timesDiv.insertBefore(slot, target);
                updateValue();
            }
        }
        
        function copyDayTo(sourceRow, targetDays) {
            const sourceStatus = sourceRow.querySelector(".oh-status-select").value;
            const sourceTimes = [];
            sourceRow.querySelectorAll(".oh-time-slot").forEach(slot => {
                sourceTimes.push({
                    open: slot.querySelector(".oh-time-open").value,
                    close: slot.querySelector(".oh-time-close").value
                });
            });
            
            let targets = [];
            if (targetDays === "weekdays") {
                targets = ["monday", "tuesday", "wednesday", "thursday", "friday"];
            } else if (targetDays === "weekend") {
                targets = ["saturday", "sunday"];
            } else if (targetDays === "all") {
                targets = WEEKDAY_KEYS;
            } else {
                targets = [targetDays];
            }
            
            targets.forEach(day => {
                if (day === sourceRow.dataset.day) return;
                
                const row = container.querySelector(".oh-day-row[data-day=\"" + day + "\"]");
                if (!row) return;
                
                // Status setzen
                row.querySelector(".oh-status-select").value = sourceStatus;
                const timesDiv = row.querySelector(".oh-day-times");
                timesDiv.style.display = (sourceStatus === "open") ? "" : "none";
                
                const colors = { closed: "#d9534f", "24h": "#5cb85c", open: "#5bc0de" };
                row.style.borderLeftColor = colors[sourceStatus] || "#5bc0de";
                
                // Zeiten kopieren
                timesDiv.querySelectorAll(".oh-time-slot").forEach(s => s.remove());
                sourceTimes.forEach((time, i) => {
                    const slot = createTimeSlot(time.open, time.close, i > 0);
                    timesDiv.insertBefore(slot, timesDiv.querySelector(".oh-add-time"));
                });
            });
            
            updateValue();
        }
        
        function createTimeSlot(openTime, closeTime, showRemove) {
            const div = document.createElement("div");
            div.className = "oh-time-slot";
            div.style.cssText = "display: flex; align-items: center; gap: 8px; margin-bottom: 5px;";
            
            div.innerHTML = \'<input type="time" class="form-control input-sm oh-time-open" value="\' + openTime + \'" style="width: 110px;">\' +
                \'<span style="color: #666;">–</span>\' +
                \'<input type="time" class="form-control input-sm oh-time-close" value="\' + closeTime + \'" style="width: 110px;">\' +
                (showRemove ? \'<button type="button" class="btn btn-xs btn-danger oh-remove-time" title="Zeitfenster entfernen"><i class="rex-icon fa-trash"></i></button>\' : "");
            
            return div;
        }
        
        function createSpecialEntry(index, data) {
            const div = document.createElement("div");
            div.className = "oh-special-entry panel panel-default";
            div.dataset.index = index;
            
            let timesHtml = "";
            const times = data.times || [{ open: "09:00", close: "14:00" }];
            times.forEach((time, i) => {
                timesHtml += \'<div class="oh-time-slot" style="display: flex; align-items: center; gap: 8px; margin-bottom: 5px;">\' +
                    \'<input type="time" class="form-control input-sm oh-time-open" value="\' + time.open + \'" style="width: 110px;">\' +
                    \'<span style="color: #666;">–</span>\' +
                    \'<input type="time" class="form-control input-sm oh-time-close" value="\' + time.close + \'" style="width: 110px;">\' +
                    (i > 0 ? \'<button type="button" class="btn btn-xs btn-danger oh-remove-time" title="Entfernen"><i class="rex-icon fa-trash"></i></button>\' : "") +
                    \'</div>\';
            });
            
            const dateInput = data.holiday
                ? \'<input type="text" class="form-control input-sm oh-special-date oh-readonly-input" value="\' + data.date + \'" readonly><small class="text-muted">\' + (data.date.indexOf("easter") === 0 ? "Beweglich" : "jedes Jahr") + \'</small>\'
                : \'<input type="date" class="form-control input-sm oh-special-date" value="\' + data.date + \'" aria-label="Datum (von)"><small class="text-muted">\' + (data.range ? "von" : "Datum") + \'</small><label class="oh-yearly"><input type="checkbox" class="oh-special-yearly"> jedes Jahr</label>\';
            const endInput = data.holiday ? "" :
                \'<div class="oh-special-end-wrap" style="flex: 0 0 140px;"><input type="date" class="form-control input-sm oh-special-date-end" value="\' + (data.date_end || "") + \'" min="\' + data.date + \'" aria-label="bis (optional)"><small class="text-muted">bis (optional)</small></div>\';

            div.innerHTML = \'<div class="panel-body" style="display: flex; align-items: flex-start; gap: 10px; flex-wrap: wrap;">\' +
                \'<div style="flex: 0 0 140px;">\' + dateInput + \'</div>\' + endInput +
                \'<div style="flex: 0 0 180px;"><input type="text" class="form-control input-sm oh-special-name" value="\' + escapeAttr(data.name || "") + \'" placeholder="\' + (data.range ? "z. B. Betriebsferien" : "Bezeichnung") + \'"><small class="text-muted oh-past-badge" hidden><i class="rex-icon fa-history"></i> vorbei</small></div>\' +
                \'<div style="flex: 0 0 130px;"><select class="form-control input-sm oh-special-status">\' +
                    \'<option value="open"\' + (data.status === "open" ? " selected" : "") + \'>Geöffnet</option>\' +
                    \'<option value="closed"\' + (data.status === "closed" ? " selected" : "") + \'>Geschlossen</option>\' +
                \'</select></div>\' +
                \'<div class="oh-special-times" style="flex: 1;\' + (data.status !== "open" ? " display: none;" : "") + \'">\' +
                    timesHtml +
                    \'<button type="button" class="btn btn-xs btn-success oh-add-special-time" style="margin-top: 3px;"><i class="rex-icon fa-plus"></i></button>\' +
                \'</div>\' +
                \'<div><button type="button" class="btn btn-xs btn-danger oh-remove-special" title="Entfernen"><i class="rex-icon fa-trash"></i></button></div>\' +
            \'</div>\';
            
            if (data.holiday) {
                div.dataset.holiday = "true";
            }
            
            return div;
        }
        
        function updateValue() {
            const data = {
                regular: {},
                special: [],
                note: ""
            };
            
            // Reguläre Zeiten sammeln
            container.querySelectorAll(".oh-day-row").forEach(row => {
                const day = row.dataset.day;
                const status = row.querySelector(".oh-status-select").value;
                const times = [];
                
                if (status === "open") {
                    row.querySelectorAll(".oh-time-slot").forEach(slot => {
                        times.push({
                            open: slot.querySelector(".oh-time-open").value,
                            close: slot.querySelector(".oh-time-close").value
                        });
                    });
                }
                
                data.regular[day] = { status: status, times: times };
            });
            
            // Sonderzeiten sammeln
            container.querySelectorAll(".oh-special-entry").forEach(entry => {
                const status = entry.querySelector(".oh-special-status").value;
                const times = [];
                
                if (status === "open") {
                    entry.querySelectorAll(".oh-time-slot").forEach(slot => {
                        times.push({
                            open: slot.querySelector(".oh-time-open").value,
                            close: slot.querySelector(".oh-time-close").value
                        });
                    });
                }
                
                const dates = specialDates(entry);
                const item = {
                    date: dates.date,
                    name: entry.querySelector(".oh-special-name").value,
                    status: status,
                    times: times,
                    holiday: entry.dataset.holiday === "true"
                };
                if (dates.date_end) {
                    item.date_end = dates.date_end;
                }
                data.special.push(item);
            });
            
            // Hinweis-Text sammeln
            const noteInput = container.querySelector(".opening-hours-note-input");
            if (noteInput) {
                data.note = noteInput.value.trim();
            }
            
            valueInput.value = JSON.stringify(data);
            updatePreview();
        }
        
        // ---- Regeln wie OpeningHoursHelper (Sonderzeit vor regulärer Zeit, einzelner Tag vor Zeitraum)
        function pad(n) { return (n < 10 ? "0" : "") + n; }
        function iso(d) { return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()); }
        function easterDate(year) {
            const a = year % 19, b = Math.floor(year / 100), c = year % 100, d = Math.floor(b / 4), e = b % 4;
            const f = Math.floor((b + 8) / 25), g = Math.floor((b - f + 1) / 3), h = (19 * a + b - d - g + 15) % 30;
            const i = Math.floor(c / 4), k = c % 4, l = (32 + 2 * e + 2 * i - h - k) % 7, m = Math.floor((a + 11 * h + 22 * l) / 451);
            const month = Math.floor((h + l - 7 * m + 114) / 31), day = ((h + l - 7 * m + 114) % 31) + 1;
            return new Date(year, month - 1, day);
        }
        function resolveSpecial(dateStr, year) {
            dateStr = String(dateStr || "");
            if (/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(dateStr)) return dateStr;
            if (/^[0-9]{2}-[0-9]{2}$/.test(dateStr)) return year + "-" + dateStr;
            if (dateStr.indexOf("easter") === 0) {
                const e = easterDate(year);
                e.setDate(e.getDate() + (parseInt(dateStr.slice(6), 10) || 0));
                return iso(e);
            }
            return null;
        }
        // Datum eines Eintrags; „jedes Jahr“ speichert nur Monat und Tag. Ende nur, wenn es nach dem Start liegt
        function specialDates(entry) {
            const start = entry.querySelector(".oh-special-date").value;
            const endInput = entry.querySelector(".oh-special-date-end");
            const yearly = entry.querySelector(".oh-special-yearly");
            let end = endInput && endInput.value > start ? endInput.value : "";
            if (yearly && yearly.checked && isFixed(start)) {
                // länger als ein Jahr ergibt jährlich keinen Sinn
                const limit = (parseInt(start.slice(0, 4), 10) + 1) + start.slice(4);
                return { date: start.slice(5), date_end: end && end < limit ? end.slice(5) : "" };
            }
            return { date: start, date_end: end };
        }
        function isYearly(dateStr) { return /^[0-9]{2}-[0-9]{2}$/.test(String(dateStr || "")); }
        function isFixed(dateStr) { return /^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(String(dateStr || "")); }
        function endOf(entry, start) {
            const end = String(entry.date_end || "");
            if (isYearly(entry.date) && isYearly(end)) {
                const y = parseInt(start.slice(0, 4), 10);
                return (y + "-" + end >= start ? y : y + 1) + "-" + end;
            }
            return isFixed(entry.date) && isFixed(end) && end >= start ? end : start;
        }
        function dayRule(data, d) {
            const date = iso(d), year = d.getFullYear();
            let range = null;
            for (const sp of data.special || []) {
                const start = resolveSpecial(sp.date, year);
                if (!start) continue;
                const end = endOf(sp, start);
                if (end !== start) {
                    let inRange = start <= date && date <= end;
                    if (!inRange && isYearly(sp.date)) {
                        // über Silvester: im Vorjahr begonnen
                        const prev = resolveSpecial(sp.date, year - 1);
                        inRange = prev <= date && date <= endOf(sp, prev);
                    }
                    if (!range && inRange) range = sp;
                    continue;
                }
                if (start === date) return { status: sp.status || "closed", times: sp.times || [], special: sp };
            }
            if (range) return { status: range.status || "closed", times: range.times || [], special: range };
            const key = WEEKDAY_KEYS[d.getDay() === 0 ? 6 : d.getDay() - 1];
            const reg = (data.regular || {})[key] || { status: "closed", times: [] };
            return { status: reg.status || "closed", times: reg.times || [], special: null };
        }
        function occurrence(entry, todayIso) {
            if (isFixed(entry.date)) {
                const end = endOf(entry, entry.date);
                return { start: entry.date, end: end, past: end < todayIso, recurring: false };
            }
            const year = parseInt(todayIso.slice(0, 4), 10);
            for (const y of [year - 1, year, year + 1]) {
                const start = resolveSpecial(entry.date, y);
                if (!start) return null;
                const end = endOf(entry, start);
                if (end >= todayIso) return { start: start, end: end, past: false, recurring: true };
            }
            return null;
        }
        function slotsText(rule) {
            if (rule.status === "closed") return "Geschlossen";
            if (rule.status === "24h") return "24 Stunden geöffnet";
            const t = (rule.times || []).filter(s => s.open && s.close).map(s => s.open + " – " + s.close);
            return t.length ? t.join(", ") + " Uhr" : "–";
        }
        function shortDate(isoStr) { const p = isoStr.split("-"); return p[2] + "." + p[1] + "."; }

        // Vergangene einmalige Sonderzeiten markieren (live, auch nach dem Ändern eines Datums)
        function markPast() {
            const todayIso = iso(new Date());
            let count = 0;
            container.querySelectorAll(".oh-special-entry").forEach(entry => {
                const occ = occurrence(specialDates(entry), todayIso);
                const past = !!(occ && occ.past);
                entry.classList.toggle("oh-special-entry--past", past);
                const badge = entry.querySelector(".oh-past-badge");
                if (badge) badge.hidden = !past;
                if (past) count++;
            });
            const btn = container.querySelector(".oh-remove-past");
            if (btn) {
                btn.hidden = count === 0;
                const c = btn.querySelector(".oh-past-count");
                if (c) c.textContent = count;
            }
        }

        function updatePreview() {
            const previewDiv = container.querySelector(".opening-hours-preview");
            if (!previewDiv) return;
            markPast();
            let data;
            try { data = JSON.parse(valueInput.value || "{}"); } catch (err) { data = {}; }
            if (!data.regular) {
                // leeres Feld: Vorschau aus den angezeigten Zeiten
                data = { regular: {}, special: [] };
                container.querySelectorAll(".oh-day-row").forEach(row => {
                    const times = [];
                    row.querySelectorAll(".oh-time-slot").forEach(slot => times.push({ open: slot.querySelector(".oh-time-open").value, close: slot.querySelector(".oh-time-close").value }));
                    data.regular[row.dataset.day] = { status: row.querySelector(".oh-status-select").value, times: times };
                });
            }

            if (!previewDiv.querySelector(".oh-pv-out")) {
                previewDiv.innerHTML = "<div class=\"oh-pv-controls\"><label>Woche mit dem</label>"
                    + "<input type=\"date\" class=\"form-control input-sm oh-pv-date\" aria-label=\"Datum für die Vorschau\">"
                    + "<button type=\"button\" class=\"btn btn-xs btn-default oh-pv-step\" data-step=\"-7\" title=\"Vorige Woche\"><i class=\"rex-icon fa-chevron-left\"></i></button>"
                    + "<button type=\"button\" class=\"btn btn-xs btn-default oh-pv-step\" data-step=\"0\">Heute</button>"
                    + "<button type=\"button\" class=\"btn btn-xs btn-default oh-pv-step\" data-step=\"7\" title=\"Nächste Woche\"><i class=\"rex-icon fa-chevron-right\"></i></button>"
                    + "</div><div class=\"oh-pv-out\" aria-live=\"polite\"></div>";
                previewDiv.querySelector(".oh-pv-date").value = iso(new Date());
            }
            const dateInput = previewDiv.querySelector(".oh-pv-date");
            const base = dateInput.value ? new Date(dateInput.value + "T12:00:00") : new Date();
            const monday = new Date(base);
            monday.setDate(base.getDate() - (base.getDay() === 0 ? 6 : base.getDay() - 1));
            const todayIso = iso(new Date());

            // Status für den gewählten Tag (zur aktuellen Uhrzeit)
            const now = new Date();
            const pick = dayRule(data, base);
            const clock = pad(now.getHours()) + ":" + pad(now.getMinutes());
            const openNow = pick.status === "24h" || (pick.status === "open" && (pick.times || []).some(s => s.open && s.close && clock >= s.open && (clock < s.close || s.close <= s.open)));
            const reason = pick.special && pick.special.name ? " · " + escapeHtml(pick.special.name) : "";
            let html = "<p class=\"oh-pv-status\"><strong>" + (iso(base) === todayIso ? "Jetzt" : "Am " + shortDate(iso(base)) + " um " + clock + " Uhr") + ": "
                + (openNow ? "<span class=\"text-success\">geöffnet</span>" : "<span class=\"text-danger\">geschlossen</span>") + "</strong>" + reason + "</p>";

            html += "<table class=\"oh-preview-table\"><thead><tr><th>Tag</th><th>Datum</th><th>Öffnungszeiten</th></tr></thead><tbody>";
            for (let i = 0; i < 7; i++) {
                const d = new Date(monday);
                d.setDate(monday.getDate() + i);
                const rule = dayRule(data, d);
                const isToday = iso(d) === todayIso;
                const cls = [isToday ? "oh-today" : "", rule.special ? "oh-pv-special" : ""].join(" ").trim();
                html += "<tr class=\"" + cls + "\"><td>" + WEEKDAYS[WEEKDAY_KEYS[i]] + (isToday ? " <small>(heute)</small>" : "") + "</td>"
                    + "<td class=\"oh-pv-date-cell\">" + shortDate(iso(d)) + "</td>"
                    + "<td class=\"" + (rule.status === "closed" ? "oh-closed" : (rule.status === "24h" ? "oh-24h" : "")) + "\">" + slotsText(rule)
                    + (rule.special ? " <span class=\"oh-pv-reason\"><i class=\"rex-icon fa-calendar\"></i> " + escapeHtml(rule.special.name || "Sonderzeit") + "</span>" : "") + "</td></tr>";
            }
            html += "</tbody></table>";

            // Kommende Sonderzeiten (laufende und die nächsten 12 Monate), chronologisch
            const upcoming = (data.special || []).map(sp => ({ sp: sp, occ: occurrence(sp, todayIso) }))
                .filter(x => x.occ && !x.occ.past)
                .sort((a, b) => a.occ.start < b.occ.start ? -1 : (a.occ.start > b.occ.start ? 1 : 0));
            if (upcoming.length) {
                html += "<div class=\"oh-preview-special\"><h4><i class=\"rex-icon fa-calendar\"></i> Kommende Sonderzeiten</h4><table class=\"oh-preview-table\"><tbody>";
                upcoming.forEach(x => {
                    const when = x.occ.end !== x.occ.start ? shortDate(x.occ.start) + " – " + shortDate(x.occ.end) : shortDate(x.occ.start);
                    const running = x.occ.start <= todayIso ? " <small class=\"text-success\">(läuft)</small>" : "";
                    html += "<tr><td>" + escapeHtml(x.sp.name || "Sonderzeit") + running + "</td><td class=\"oh-pv-date-cell\">" + when + "</td><td class=\"" + (x.sp.status === "closed" ? "oh-closed" : "") + "\">" + slotsText({ status: x.sp.status || "closed", times: x.sp.times || [] }) + "</td></tr>";
                });
                html += "</tbody></table></div>";
            }
            previewDiv.querySelector(".oh-pv-out").innerHTML = html;
        }
        
        function formatDate(dateStr) {
            if (dateStr.indexOf("easter") !== -1) return "beweglich";
            if (dateStr.match(/^\\d{2}-\\d{2}$/)) {
                const [month, day] = dateStr.split("-");
                return day + "." + month + ".";
            }
            const parts = dateStr.split("-");
            if (parts.length === 3) {
                return parts[2] + "." + parts[1] + "." + parts[0];
            }
            return dateStr;
        }
        
        function escapeHtml(str) {
            return String(str).replace(/[&<>"\']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "\\"": "&quot;", "\\\'": "&#39;" }[c]));
        }

        function escapeAttr(str) {
            return escapeHtml(str);
        }

        function debounce(fn, delay) {
            let timer;
            return function(...args) {
                clearTimeout(timer);
                timer = setTimeout(() => fn.apply(this, args), delay);
            };
        }
        
        // Initiale Vorschau; ein leeres Feld bleibt leer, bis etwas geändert wird
        // (sonst würden beim Speichern ungefragt die Standardzeiten übernommen)
        if (valueInput.value) {
            updateValue();
        } else {
            updatePreview();
        }
    }
})();
</script>';
    }
}
