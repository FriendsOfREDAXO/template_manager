# Changelog

Alle wichtigen Änderungen am Template Manager werden in dieser Datei dokumentiert.

## [1.13.0] - 2026-12-03

### Added – Website-Symbol und App
- **Neuer Feldtyp `favicon`:** erzeugt je Domain Favicon (ICO 16/32/48, PNG), Apple-Symbol, Android- und „maskable“-Symbol sowie das Web-App-Manifest – aus einem Bild des Medienpools (SVG über Imagick) oder als Buchstaben-Symbol (Lato Bold mitgeliefert, OFL). Mit App-Name, Kurzname, Farbe der Browserleiste und Starthintergrund; Vorschau für Tab, iPhone, Android und Startbildschirm.
- `TemplateManager::faviconHead(?int $domainId = null)` gibt die Tags für den `<head>` aus (leer, solange nichts erzeugt wurde).
- Erzeugt wird beim Speichern (Einstellungsseite und Bearbeiten im Fenster); Fehler erscheinen als Hinweis.

## [1.12.1] - 2026-12-01

### Fixed
- 1.12.0 enthielt versehentlich nicht den Schutz vor veralteten Tabs aus 1.11.2 – er ist wieder da. Bitte 1.12.0 überspringen

## [1.12.0] - 2026-12-01

### Added – Öffnungszeiten
- 🔁 **Sonderzeiten „jedes Jahr“**: einzelne Tage und Zeiträume, auch über Silvester (27.12. – 05.01.). Gespeichert als `MM-DD`, bei Zeiträumen mit `date_end` als `MM-DD`; das Formular zeigt das nächste Vorkommen
- `OpeningHoursHelper` rechnet jährliche Zeiträume in Status, Woche, nächster Öffnung, kommenden Sonderzeiten und schema.org ein; Vorschau im Formular ebenso

### Fixed
- Eigene jährliche Einträge (`MM-DD` ohne Feiertag) gingen im Formular beim Speichern verloren
- Feste Feiertage zeigen „jedes Jahr“ statt „Beweglich“

## [1.11.2] - 2026-11-30

### Fixed
- 🛡️ **Verlorene Änderungen bei mehreren offenen Tabs oder Personen:** Das Formular überträgt alle Felder; ein veralteter Tab setzte beim Speichern neuere Werte ohne Hinweis zurück. Inzwischen geänderte Werte bleiben jetzt erhalten, wenn das Feld nicht selbst bearbeitet wurde. Wurde dasselbe Feld an beiden Stellen bearbeitet, gilt die letzte Eingabe – mit Hinweis und vorherigem Wert. Gilt für Einstellungen, globale Werte und das Bearbeiten im Fenster

## [1.11.1] - 2026-11-30

### Changed
- 📖 README mit Intro-Bild, Screenshots und Abschnitt „Farben mit Vorschlägen“ (keine Änderungen am Code)

## [1.11.0] - 2026-11-30

### Added
- 🎨 `color`: **Farbvorschläge** als anklickbare Farbfelder neben dem freien Farbwähler (`#ff7800:Orange,#2b7bb9:Blau` – der erste Wert ist der Standard)
- `color`: Hex-Wert lässt sich eintippen oder einfügen
- ↩️ **„Alle Farben auf Standard zurücksetzen“** in Gruppen mit mindestens zwei Farbfeldern (setzt nur Farben, gespeichert wird erst mit „Speichern“)

### Fixed
- `color`: Der Hex-Text folgte dem Farbwähler nicht (JavaScript-Fehler durch den Feldnamen)
- `color`: Ohne gespeicherten Wert wurde Schwarz gespeichert, auch wenn ein Standard hinterlegt ist

## [1.10.0] - 2026-11-29

Erweiterungen aus dem Praxiseinsatz (Galerie mit zwei Standorten, Betriebsferien, Hinweise auf der Startseite).

### Added – Öffnungszeiten-Feld
- 👁️ **Vorschau für eine frei wählbare Woche** (Datum, vor/zurück, Heute): tatsächliche Zeiten je Tag mit allen Sonderzeiten, Feiertagen und Zeiträumen, Sondertage markiert mit ihrem Namen, dazu der Status („Am 28.12. um 16:44 Uhr: geschlossen · Betriebsferien“)
- 📅 **Kommende Sonderzeiten** in der Vorschau chronologisch, laufende markiert
- Sonderzeiten-Liste **chronologisch sortiert** (wiederkehrende Feiertage nach ihrem nächsten Termin); **vergangene einmalige Einträge** ausgegraut mit „vorbei“ und Knopf **„Vergangene entfernen“** (wiederkehrende Feiertage bleiben)
- Platzhalter der Bezeichnung weist darauf hin, dass sie auf der Website als Grund erscheint

### Added – OpeningHoursHelper
- `getCurrentStatus()`: zusätzlich `reason` (Name der Sonderzeit), `is_special`, `closes_at`, `reopens_at` (nach einer Pause), `closing_soon` (Standard 30 Min., `setClosingSoonMinutes()`), `detail_label` („bis 13:00 Uhr, danach wieder ab 14:00 Uhr“) – bestehende Schlüssel unverändert
- `getWeek()` – Woche Mo–So mit den gültigen Zeiten inkl. Sonderzeiten
- `getUpcomingSpecial($withinDays, $limit)` – laufende und kommende Sonderzeiten mit Vorlauf, `days_until`
- `getRegularSummary()` – gleiche Zeiten auch an nicht aufeinanderfolgenden Tagen zusammengefasst („Mi + Fr“)
- `getSchemaOrg()` – `OpeningHoursSpecification` inkl. Sonderzeiten (`validFrom`/`validThrough`)
- `resolveOccurrence()` – nächstes Vorkommen einer Sonderzeit
- `setNow()` / `getNow()` – Bezugszeitpunkt für Vorschau und Tests; alle Berechnungen nutzen ihn

### Fixed
- Wiederkehrende Feiertage (MM-DD, Ostern ±) fehlten als „kommend“, sobald ihr Termin im laufenden Jahr vorbei war (nach Weihnachten kein Neujahr) – `getUpcomingSpecial()` nimmt den Termin im nächsten Jahr

## [1.9.0] - 2026-11-29

### Changed – übersichtlicher für Redakteure
- 🧭 **Kompakte Kopfzeile** statt des großen Auswahlkastens: Template- und Domain-Auswahl erscheinen nur, wenn es mehr als eine Möglichkeit gibt; sonst steht die Domain als Text da. „Einstellungen kopieren nach …“ ist ein unauffälliger Knopf rechts
- 🌐 **Eine Sprache = keine Sprach-Tabs** und kein Sprach-Hinweiskasten (Einstellungen und globale Werte)
- ▦ **Felder im Raster:** kurze Felder (Text, Telefon, E-Mail, Auswahl, Datum, Checkbox, Link, Medium …) stehen nebeneinander, lange (Textbereiche, Listen, Öffnungszeiten, Hinweise) über die volle Breite – auch im Einstellungsfenster
- 📝 **Beschreibung als Hilfetext unter dem Label** statt klein in Klammern im Label
- Pseudo-Domain „default“ heißt in der Auswahl „Standard-Domain (alle übrigen Adressen)“, sobald es echte Domains gibt
- Nur ein Template mit Einstellungen: *Einstellungen* führt direkt zum Formular
- Gruppen-Hinweis „x leer“ nicht mehr in Warnfarbe

### Added – sicherer bedienen
- ↩️ **Standard wiederherstellen** je Feld (Text, Auswahl, Farbe, Datum, Checkbox, Textbereich) – erscheint nur, solange der Wert vom Standard abweicht, mit Anzeige des Standards (bei Auswahllisten die Bezeichnung statt des Schlüssels)
- ✏️ **Ungespeicherte Änderungen** werden am Feld markiert und in der Speicherleiste gezählt; beim Verlassen der Seite fragt der Browser nach
- `FieldRendererManager::renderFieldBlock()`, `::renderResetControl()`, `::isWide()` für eigene Seiten

### Removed
- Hinweis „Standardwert: …“ unter jedem Feld (zeigte bei Auswahllisten die komplette Optionsliste). `AbstractFieldRenderer::renderFormGroupEnd()` gibt nur noch `</div>` aus, der Parameter `$showDefault` bleibt für eigene Renderer erhalten

## [1.8.0] - 2026-10-30

### Added
- 📅 **Öffnungszeiten – Zeiträume** – Sonderzeiten können jetzt von–bis gelten (z. B. Betriebsferien vom 01.12. bis 20.12.), statt jeden Tag einzeln einzutragen
  - Backend: Knopf *Zeitraum hinzufügen*, bei individuellen Einträgen Feld *bis (optional)*; ein Ende vor dem Start wird korrigiert
  - Datenformat: optionales `date_end` (YYYY-MM-DD) – bestehende Einträge bleiben unverändert gültig
  - Ein einzelner Tag hat Vorrang vor einem Zeitraum (z. B. ein geöffneter Tag mitten in den Betriebsferien)
  - `getSpecial()` liefert `is_range`, `date_end`, `date_end_resolved`, `is_current`; `date_formatted` z. B. „01.12. – 20.12.“, über den Jahreswechsel mit Jahr; laufende Zeiträume bleiben bei `$futureOnly` sichtbar
- `OpeningHoursHelper::getForDate()` – gültige Zeiten eines Tages inkl. Sonderzeit/Zeitraum (`is_special`, `special_name`)

### Fixed
- 🐞 **Öffnungszeiten-Feld nur im ersten Feld bedienbar** – das Skript lief direkt hinter dem ersten Feld, bevor weitere Felder (z. B. eine zweite Öffnungszeit oder andere Sprachen) existierten; dort ließen sich Tage wie Samstag/Sonntag nicht auf *Geöffnet* stellen und Änderungen wurden nicht gespeichert. Initialisierung jetzt nach dem Laden und bei `rex:ready`
- Leeres Öffnungszeiten-Feld speichert beim bloßen Öffnen keine Standardzeiten mehr
- `isOpenNow()` / `getCurrentStatus()`: Schließzeit („Schließt um …“) aus der Sonderzeit des Tages statt aus der regulären Zeit
- Zeitfenster bis Mitternacht (z. B. 18:00–00:00) gelten als geöffnet
- `getNextOpening()` schaut 62 statt 14 Tage voraus (längere Schließzeiten)
- Vorschau maskiert Bezeichnungen (HTML)

## [1.7.0] - 2026-10-05

### Added
- 🔎 **Übersicht in den Einstellungen** – Suchfeld über alle Einstellungen (Bezeichnung, Schlüssel, Beschreibung): passende Gruppen klappen auf, der Rest wird ausgeblendet; *Alle aufklappen / zuklappen*; Status je Gruppe („9 Felder · 2 leer“); mehrere Gruppen gleichzeitig offen; offene Gruppen bleiben nach dem Speichern offen (je Template/Domain/Sprache); Speichern-Leiste klebt unten
- 🔗 **Direktlinks auf Gruppen und Felder** – `#tm-group-<name>` und `#tm-field-<key>` öffnen die Gruppe, scrollen zum Feld, heben es hervor und setzen den Cursor hinein; `TemplateManager::getSettingsUrl($key, $domainId, $templateId)` baut den Link
- 🪟 **Einstellung im Fenster bearbeiten** – `TemplateManager::getSettingsLink($key, $label, $domainId)` öffnet die Gruppe eines Feldes im Overlay (Ajax über `rex_api` `template_manager_settings`, CSRF-geschützt, Rechte wie die Einstellungsseite), z. B. aus Modul-Eingaben oder Dashboards; Gestaltung wie das MediaPlace-Overlay inkl. Dunkelmodus; Widgets werden per `rex:ready` initialisiert; optional Seite nach dem Speichern neu laden

- 📍 **Feldtyp `geo` für Koordinaten** – speichert `Breite,Länge`; mit vector_maps Kartenpicker (Karte, Adresssuche, Klick), sonst Textfeld mit Formatprüfung

### Fixed
- 🎨 **Gruppen-Icons im Akkordeon** – Icons aus `--- Gruppe [fa-…] ---` wurden ohne die Klasse `rex-icon` ausgegeben und im Backend nicht angezeigt

## [1.6.0] - 2026-10-03

### Added
- 🕒 **Öffnungszeiten – nächste Öffnung auch an Folgetagen** - `OpeningHoursHelper::getNextOpening()` liefert die nächste Öffnung nach dem letzten Zeitfenster, an Ruhetagen und an Feiertagen, mit fertigem Text wie „Öffnet morgen um 11:30 Uhr“ oder „Öffnet Montag um 11:30 Uhr“ (#11)
  - Sonderzeiten haben Vorrang, `MM-DD`- und `easter±n`-Termine werden für das jeweilige Jahr aufgelöst (auch über den Jahreswechsel), 24-Stunden-Tage zählen ab 0:00
  - `getCurrentStatus()` füllt `next_change`/`next_change_label` damit, wenn heute keine weitere Öffnung ansteht, und liefert zusätzlich `next_opening`
  - Neue Übersetzungsschlüssel `labels.opens_today_at`, `labels.opens_tomorrow_at`, `labels.opens_on_at` (`{day}`)

## [1.5.1] - 2026-03-01

### Fixed
- 🔒 **Permission `template_manager[copy]` in Rollenverwaltung** - `rex_perm::register()` in `boot.php` ergänzt, damit die Kopier-Berechtigung in Benutzerrollen auswählbar ist

## [1.5.0] - 2026-03-01

### Added
- ✨ **Neuer Feldtyp `notice`** - Hinweis-, Info-, Warn- und Danger-Boxen direkt im Einstellungsformular (kein Datenbankfeld)
  - Typen: `info` (blau), `success` (grün), `warning` (orange), `danger` (rot)
  - Ideal für Erklärungen, Trennungshilfen und Warnungen zwischen Feldergruppen
- 🔄 **Domain-Einstellungen kopieren** - Settings eines Templates per Formular von einer Domain auf eine andere übertragen
  - Als Bootstrap-Collapse direkt im Auswahl-Panel eingebettet (kein Popup, kein JS)
  - Sprach-Filter: nur ausgewählte Sprachen werden kopiert
  - Option: vorhandene Werte überschreiben oder nur fehlende ergänzen
- 🔒 **Rechteverwaltung Copy** - Nur Admins oder User mit `template_manager[copy]` sehen und nutzen die Kopierfunktion
- 🌑 **Dark Mode für OpeningHours-Widget** - Vollständiger Dark-Mode-Support via CSS Custom Properties (`--oh-*`)
  - Unterstützt `body.rex-theme-dark` und `@media (prefers-color-scheme: dark)`

### Fixed
- 🐛 **YRewrite Default-Domain als „Unbekannt" angezeigt** - `getId()` gibt `null` zurück; `(int)`-Cast behebt den strikten Typvergleich

---

## [1.4.0] - 2026-02-01

### Added
- 🏢 **Globale Variablen** (`GLOBAL_SETTINGS`) - Domainübergreifende Einstellungen mit eigenem Menüpunkt
- 🔑 **Kaskadierung** - Template-Setting → Globales Setting → Default-Wert
- 📝 **Akkordeon-Gruppen** - Felder in thematische, aufklappbare Gruppen mit Font-Awesome-Icons organisieren
- 🔒 **Gruppen-Rechte** - Gruppen pro Benutzerrolle sichtbar/unsichtbar steuern

---

## [1.3.0] - 2026-01-19

### Added - OpeningHours Widget (NEU)

- ✅ **SocialLinksFieldRenderer** - Social Media Links mit Drag & Drop Sortierung (30+ Icons)

**Neuer Feldtyp `opening_hours`:**
- ✅ **OpeningHoursFieldRenderer** - Professionelle Öffnungszeiten-Verwaltung im Google My Business Style
- ✅ **OpeningHoursHelper** - Frontend-Helferklasse mit Mehrsprachigkeit (DE/EN)
- ✅ **3 Tabs im Backend**: Reguläre Zeiten | Sonderzeiten/Feiertage | Live-Vorschau

**Reguläre Öffnungszeiten:**
- ✅ **Status pro Wochentag** - Geöffnet / Geschlossen / 24h geöffnet
- ✅ **Mehrere Zeitfenster pro Tag** - z.B. für Mittagspausen (09:00-12:00, 14:00-18:00)
- ✅ **Schnellaktionen** - "Mo → Werktage kopieren", "Alle geschlossen", "Zurücksetzen"
- ✅ **Freitext/Notiz-Feld** - Für zusätzliche Hinweise (z.B. "Termine nach Vereinbarung")

**Feiertage & Sonderzeiten:**
- ✅ **15 vordefinierte deutsche Feiertage** - Dropdown zur schnellen Auswahl
- ✅ **Bewegliche Feiertage** - Ostern, Pfingsten, Christi Himmelfahrt, Fronleichnam automatisch berechnet
- ✅ **Individuelle Daten** - Eigene Sonderzeiten mit Namen hinzufügen
- ✅ **Robuste Oster-Berechnung** - 3 Fallback-Methoden für maximale Kompatibilität

**Frontend-Helper (`OpeningHoursHelper`):**
- ✅ **`getRegular()`** - Alle Wochentage einzeln mit Status und Zeiten
- ✅ **`getRegularGrouped()`** - Aufeinanderfolgende Tage mit gleichen Zeiten zusammengefasst (z.B. "Mo - Fr")
- ✅ **`getSpecial()`** - Sonderzeiten/Feiertage mit Datumsauflösung
- ✅ **`getCurrentStatus()`** - "Jetzt geöffnet/geschlossen" mit nächster Statusänderung
- ✅ **`isOpenNow()`** - Boolean für aktuellen Status
- ✅ **`getToday()`** - Heutiger Tag mit allen Details
- ✅ **`getNote()` / `hasNote()`** - Freitext/Notiz abrufen
- ✅ **Mehrsprachigkeit** - DE/EN integriert, erweiterbar via `setTranslations()`

**Demo-Template:**
- ✅ **Sidebar-Layout** - Öffnungszeiten in sticky Sidebar neben Hauptinhalt
- ✅ **Pulsierender Status-Badge** - Animation für "Aktuell geöffnet"
- ✅ **Kompakte gruppierte Darstellung** - Nutzt `getRegularGrouped()`
- ✅ **Sonderzeiten-Anzeige** - Mit formatiertem Datum
- ✅ **Notiz-Anzeige** - Mit Info-Icon in der Sidebar

### Fixed
- 🐛 **Auto-Repair für Feiertage** - Erkennt und repariert korrupte Daten beim Laden

### Changed
- 📝 **README komplett erweitert** - Ausführliche Dokumentation mit Beispielen
- 📝 **Demo-Template aktualisiert** - Zeigt alle OpeningHours-Features

---

## [1.2.0] - 2026-01-15

### Added - Social Links & External Linklist
- ✅ **ExternalLinklistFieldRenderer** - Externe Links mit Live-Vorschau und Validierung

---

## [1.1.0] - 2026-01-10

### Added - Category Feldtypen
- ✅ **CategoryFieldRenderer** - Hierarchische Kategorie-Auswahl mit Einrückung
- ✅ **CategoryListFieldRenderer** - Mehrfachauswahl von Kategorien

---

## [1.0.0] - Initial Release

### Added
- ✅ **Extension Point System** - `TEMPLATE_MANAGER_FIELD_RENDERERS` für eigene Feldtypen
- ✅ **Field Renderer Architecture** - Saubere Trennung der Feldtyp-Logik
  - `FieldRendererInterface` - Interface für alle Renderer
  - `AbstractFieldRenderer` - Basisklasse mit Hilfsmethoden
  - `FieldRendererManager` - Zentrale Verwaltung aller Renderer
- ✅ **Standard Field Renderer:**
  - `InputFieldRenderer` - text, email, url, tel, number, date, datetime-local, time, color
  - `TextareaFieldRenderer` - textarea, cke5
  - `SelectFieldRenderer` - select, colorselect, sqlselect
  - `CheckboxFieldRenderer` - checkbox
  - `MediaLinkFieldRenderer` - media, medialist, link, linklist
  - `CategoryFieldRenderer` - **NEU:** Hierarchische Kategorie-Auswahl
  - `CategoryListFieldRenderer` - **NEU:** Mehrfachauswahl von Kategorien

### Changed
- 🔄 **Refactoring:** `pages/config.php` - Alte `renderSettingField()` Funktion entfernt
- 🔄 **Refactoring:** Field Rendering erfolgt nun über `FieldRendererManager`
- 📝 **Dokumentation:** README mit Extensibility-Dokumentation aktualisiert
- 📝 **Dokumentation:** Neue Datei `EXTERNAL_FIELD_RENDERER_EXAMPLE.md` mit Beispielen

### Removed
- ❌ **ENTFERNT:** Feldtyp `banner_select` - Externe Addons müssen eigene Field Renderer registrieren
- ❌ **ENTFERNT:** Feldtyp `uikit_theme_select` - Externe Addons müssen eigene Field Renderer registrieren
- ❌ **ENTFERNT:** Klasse `BannerSelectWidget` - Durch Field Renderer System ersetzt
- ❌ **ENTFERNT:** Klasse `BannerSelectFieldRenderer` - Durch Extension Point System ersetzt

### Migration für externe Feldtypen

Wenn Sie `banner_select` verwenden, muss das `uikit_banner_design` Addon einen eigenen Field Renderer bereitstellen:

```php
// In boot.php des uikit_banner_design Addons
rex_extension::register('TEMPLATE_MANAGER_FIELD_RENDERERS', function($ep) {
    $renderers = $ep->getSubject();
    $renderers[] = new \UikitBannerDesign\TemplateManagerFieldRenderer();
    return $renderers;
});
```

Siehe [EXTERNAL_FIELD_RENDERER_EXAMPLE.md](EXTERNAL_FIELD_RENDERER_EXAMPLE.md) für vollständige Beispiele.

### Warum diese Änderungen?

**Problem:** `banner_select` und `uikit_theme_select` sind spezifisch für nicht-öffentliche, kommerzielle Addons:
- 🔒 Nicht frei verfügbar
- 🔒 Können nicht angefragt werden
- 🔒 Gehören nicht in den Core

**Lösung:** Extension Point System ermöglicht externen Addons ihre eigenen Feldtypen zu registrieren:
- ✅ Saubere Trennung
- ✅ Keine Core-Abhängigkeiten von proprietären Addons
- ✅ Erweiterbar für beliebige Addons
- ✅ Bessere Wartbarkeit

### API-Kompatibilität

Die bestehende Frontend-API bleibt **vollständig kompatibel**:

```php
// Funktioniert weiterhin wie gewohnt
TemplateManager::get('tm_company_name');
TemplateManager::getAll();
```

Nur die Implementierung der Field Renderer wurde modernisiert.
