<?php

use FriendsOfRedaxo\TemplateManager\FieldRendererManager;
use FriendsOfRedaxo\TemplateManager\SaveGuard;
use FriendsOfRedaxo\TemplateManager\TemplateManager;
use FriendsOfRedaxo\TemplateManager\TemplateParser;

$addon = rex_addon::get('template_manager');

// Erfolgs-Meldung nach Import anzeigen
if (rex_request('import_success', 'int')) {
    $templateId = rex_request('template_id', 'int');
    echo rex_view::success($addon->i18n('template_manager_setup_import_success', $templateId));
}

// Alle Templates mit DOMAIN_SETTINGS holen
$parser = new TemplateParser();
$templates = $parser->getAllTemplates();

// Alle YRewrite Domains holen und sortieren (Default-Domain ans Ende)
$domains = rex_yrewrite::getDomains();
usort($domains, static function ($a, $b) {
    $aId = $a->getId();
    $bId = $b->getId();

    // Domains ohne ID (leer oder 0) ans Ende
    if (empty($aId) && !empty($bId)) {
        return 1;
    }
    if (!empty($aId) && empty($bId)) {
        return -1;
    }

    // Ansonsten alphabetisch nach Namen
    return strcmp($a->getName(), $b->getName());
});

// Alle Sprachen
$clangs = rex_clang::getAll();

// Template auswählen
$selectedTemplateId = rex_request('template_id', 'int', $templates[0]['id'] ?? 0);

// Domain ID ermitteln - array_key_first gibt bei YRewrite Domains einen String zurück!
$firstDomainId = 0;
if (!empty($domains)) {
    $firstDomain = reset($domains);
    $firstDomainId = $firstDomain ? $firstDomain->getId() : 0;
}
$selectedDomainId = (int) rex_request('domain_id', 'int', $firstDomainId);

$currentUser = rex::getUser();
$canCopy = $currentUser && ($currentUser->isAdmin() || $currentUser->hasPerm('template_manager[copy]'));

// POST: Domain-Einstellungen kopieren
if ($canCopy && rex_post('copy_settings', 'bool')) {
    $manager = new TemplateManager();
    $stats = $manager->copySettings(
        rex_post('template_id', 'int'),
        rex_post('source_domain_id', 'int'),
        rex_post('target_domain_id', 'int'),
        rex_post('clang_ids', 'array', []),
        (bool) rex_post('overwrite', 'int', 1)
    );
    $msg = $addon->i18n('template_manager_copy_done', $stats['copied'], $stats['skipped'], $stats['errors']);
    echo rex_view::success($msg);
}

// POST: Settings speichern
if (rex_post('save', 'bool')) {
    $templateId = rex_post('template_id', 'int');
    $domainId = rex_post('domain_id', 'int');
    $allSettings = rex_post('settings', 'array', []);

    $manager = new TemplateManager();

    // Stand aller Sprachen vor dem Speichern: Werte, die inzwischen an anderer Stelle geändert wurden, nicht überschreiben
    $base = SaveGuard::fromRequest('tm_base');
    $untouched = SaveGuard::fromRequest('tm_untouched');
    $current = [];
    foreach (array_keys($allSettings) as $clangId) {
        $current[$clangId] = $manager->getTemplateConfigForDomain($templateId, $domainId, (int) $clangId);
    }
    $labels = TemplateParser::getTemplateSettings($templateId)['settings'] ?? [];
    $kept = [];
    $overwritten = [];

    // Für jede Sprache speichern
    foreach ($allSettings as $clangId => $settings) {
        if (!empty($settings)) {
            $result = SaveGuard::filter((int) $clangId, $settings, $current[$clangId], $base, $untouched);
            $suffix = count($clangs) > 1 ? ' (' . (rex_clang::get((int) $clangId)?->getName() ?? $clangId) . ')' : '';
            foreach ($result['kept'] as $key) {
                $kept[] = ($labels[$key]['label'] ?? $key) . $suffix;
            }
            foreach ($result['overwritten'] as $key => $old) {
                $overwritten[($labels[$key]['label'] ?? $key) . $suffix] = $old;
            }
            $manager->saveSettings($templateId, $domainId, (int) $clangId, $result['values']);
        }
    }

    echo rex_view::success($addon->i18n('template_manager_saved'));
    foreach (\FriendsOfRedaxo\TemplateManager\Favicon::messages() as $message) {
        echo str_starts_with($message, 'Website-Symbol erzeugt') ? rex_view::info(rex_escape($message)) : rex_view::warning(rex_escape($message));
    }
    foreach (SaveGuard::messages($kept, $overwritten) as $message) {
        echo rex_view::warning(rex_escape($message));
    }
}

// Aktuelle Domain-Info ermitteln (wird für Copy-Button und Panel benötigt)
$currentDomainName = 'Unbekannt';
foreach ($domains as $domain) {
    if ((int) $domain->getId() === $selectedDomainId) {
        $currentDomainName = $domain->getName();
        break;
    }
}

// Copy-Variablen vorbereiten
$showCopyBtn = $canCopy && count($domains) > 1;
$copyTargetOptions = '';
$copyLangChecks = '';
if ($showCopyBtn) {
    foreach ($domains as $domain) {
        if ((int) $domain->getId() === $selectedDomainId) {
            continue;
        }
        $copyTargetOptions .= '<option value="' . rex_escape($domain->getId()) . '">' . rex_escape('default' === $domain->getName() ? $addon->i18n('template_manager_domain_default') : $domain->getName()) . '</option>';
    }
    foreach ($clangs as $clang) {
        $copyLangChecks .= '<label class="checkbox-inline">';
        $copyLangChecks .= '<input type="checkbox" name="clang_ids[]" value="' . $clang->getId() . '" checked> ';
        $copyLangChecks .= rex_escape($clang->getName());
        $copyLangChecks .= '</label>';
    }
}

// Template & Domain: kompakte Kopfzeile – eine Auswahlliste nur, wenn es mehr als eine Möglichkeit gibt
$domainLabel = static fn ($domain): string => 'default' === $domain->getName() && count($domains) > 1
    ? $addon->i18n('template_manager_domain_default')
    : $domain->getName();
$content = '<div class="tm-context">';
if (count($templates) > 1) {
    $content .= '<div class="tm-context__item"><label for="template-select"><i class="rex-icon fa-file-code-o" aria-hidden="true"></i> ' . $addon->i18n('template_manager_select_template') . '</label>';
    $content .= '<select class="form-control selectpicker" data-size="10" data-live-search="true" data-width="auto" id="template-select" onchange="window.location.href=\'?page=template_manager/config&template_id=\'+this.value+\'&domain_id=' . $selectedDomainId . '\'">';
    foreach ($templates as $tpl) {
        $selected = $tpl['id'] === $selectedTemplateId ? 'selected' : '';
        $content .= '<option value="' . $tpl['id'] . '" ' . $selected . '>' . rex_escape($tpl['name']) . '</option>';
    }
    $content .= '</select></div>';
}
if (count($domains) > 1) {
    $content .= '<div class="tm-context__item"><label for="domain-select"><i class="rex-icon fa-globe" aria-hidden="true"></i> ' . $addon->i18n('template_manager_select_domain') . '</label>';
    $content .= '<select class="form-control selectpicker" data-size="10" data-width="auto" id="domain-select" onchange="window.location.href=\'?page=template_manager/config&template_id=' . $selectedTemplateId . '&domain_id=\'+this.value">';
    foreach ($domains as $domain) {
        $selected = (int) $domain->getId() === $selectedDomainId ? 'selected' : '';
        $content .= '<option value="' . $domain->getId() . '" ' . $selected . '>' . rex_escape($domainLabel($domain)) . '</option>';
    }
    $content .= '</select></div>';
} elseif ($domains) {
    $content .= '<div class="tm-context__item"><span class="tm-context__static"><i class="rex-icon fa-globe" aria-hidden="true"></i> ' . rex_escape($currentDomainName) . '</span></div>';
}
if ($showCopyBtn) {
    $content .= '<div class="tm-context__item tm-context__more">';
    $content .= '<button type="button" data-toggle="collapse" data-target="#tm-copy-panel" class="btn btn-default btn-sm" aria-expanded="false" aria-controls="tm-copy-panel">';
    $content .= '<i class="rex-icon fa-copy" aria-hidden="true"></i> ' . $addon->i18n('template_manager_copy_settings_btn');
    $content .= '</button></div>';
}
$content .= '</div>'; // tm-context

if ($showCopyBtn) {
    $copyPageUrl = rex_url::backendPage('template_manager/config', ['template_id' => $selectedTemplateId, 'domain_id' => $selectedDomainId]);
    $content .= '<div class="collapse" id="tm-copy-panel">';
    $content .= '<div class="panel panel-default" style="margin-top:8px;">';
    $content .= '<div class="panel-heading"><strong><i class="rex-icon fa-copy"></i> ' . $addon->i18n('template_manager_copy_settings_btn') . '</strong></div>';
    $content .= '<div class="panel-body">';
    $content .= '<form method="post" action="' . rex_escape($copyPageUrl) . '">';
    $content .= '<input type="hidden" name="copy_settings" value="1">';
    $content .= '<input type="hidden" name="template_id" value="' . $selectedTemplateId . '">';
    $content .= '<input type="hidden" name="source_domain_id" value="' . $selectedDomainId . '">';
    $content .= '<div class="row">';
    $content .= '<div class="col-sm-6"><div class="form-group">';
    $content .= '<label>' . $addon->i18n('template_manager_copy_source') . '</label>';
    $content .= '<p class="form-control-static"><i class="rex-icon fa-globe"></i> <strong>' . rex_escape($currentDomainName) . '</strong></p>';
    $content .= '</div></div>';
    $content .= '<div class="col-sm-6"><div class="form-group">';
    $content .= '<label for="tm-copy-target">' . $addon->i18n('template_manager_copy_target') . '</label>';
    $content .= '<select name="target_domain_id" id="tm-copy-target" class="form-control selectpicker" data-size="10" required>';
    $content .= '<option value="">' . $addon->i18n('template_manager_copy_select_domain') . '</option>';
    $content .= $copyTargetOptions;
    $content .= '</select></div></div>';
    $content .= '</div>';
    $content .= '<div class="form-group"><label>' . $addon->i18n('template_manager_copy_languages') . '</label><br>' . $copyLangChecks . '</div>';
    $content .= '<div class="form-group"><label class="checkbox-inline">';
    $content .= '<input type="checkbox" name="overwrite" value="1" checked> ' . $addon->i18n('template_manager_copy_overwrite');
    $content .= '</label></div>';
    $content .= '<button type="submit" class="btn btn-primary"><i class="rex-icon fa-copy"></i> ' . $addon->i18n('template_manager_copy_execute') . '</button>';
    $content .= '</form>';
    $content .= '</div>'; // panel-body
    $content .= '</div>'; // panel
    $content .= '</div>'; // collapse
}

$content .= '<script nonce="' . rex_response::getNonce() . '">
jQuery(function($) {
    $(".selectpicker").selectpicker("refresh");
});
</script>';;

// Template Settings laden
$templateData = null;
foreach ($templates as $tpl) {
    if ($tpl['id'] === $selectedTemplateId) {
        $templateData = $tpl;
        break;
    }
}

if (!$templateData) {
    $content = '<div class="panel panel-default">';
    $content .= '<div class="panel-body">';
    $content .= '<p>' . $addon->i18n('template_manager_no_settings') . '</p>';
    $content .= '</div>';
    $content .= '</div>';

    $fragment = new rex_fragment();
    $fragment->setVar('title', $addon->i18n('template_manager_settings'), false);
    $fragment->setVar('body', $content, false);
    echo $fragment->parse('core/page/section.php');
    exit;
}

// Formular-Body mit Tabs aufbauen (Sprach-Tabs nur bei mehreren Sprachen)
$multiLang = count($clangs) > 1;
$panel = '';

// Sprach-Tabs Content
$panel .= '<div class="tab-content">';

$guard = new SaveGuard();
foreach ($clangs as $clang) {
    $active = $clang->getId() === rex_clang::getStartId() ? 'active in' : '';
    $panel .= '<div role="tabpanel" class="tab-pane fade ' . $active . '" id="lang-' . $clang->getId() . '">';

    // Sprach-Info nur bei mehreren Sprachen (Domain + Template sind bereits oben sichtbar)
    if ($multiLang) {
    $panel .= '<div class="alert alert-info" style="margin-top: 1rem;">';
    $panel .= '<strong><i class="rex-icon fa-language"></i> ' . $addon->i18n('template_manager_config_language_label') . '</strong> ';
    $panel .= '<strong>' . rex_escape($clang->getName()) . '</strong>';
    if ($clang->getId() === rex_clang::getStartId()) {
        $panel .= ' <span class="label label-info">Fallback</span>';
    }
    $panel .= '</div>';
    }

    // Gespeicherte Werte laden
    $manager = new TemplateManager();
    $savedValues = $manager->getTemplateConfigForDomain($selectedTemplateId, $selectedDomainId, $clang->getId());

    // User-Rolle für Rechteprüfung
    $user = rex::getUser();
    $isAdmin = $user && $user->isAdmin();

    // Gruppen-basierte Darstellung mit Akkordeons
    if (!empty($templateData['groups'])) {
        // Werkzeugleiste: Suche über alle Einstellungen, alle Gruppen auf-/zuklappen
        $panel .= '<div class="tm-toolbar" data-tm-toolbar>';
        $panel .= '<div class="tm-toolbar__search"><i class="rex-icon fa-search" aria-hidden="true"></i>';
        $panel .= '<input type="search" class="form-control" data-tm-search placeholder="' . rex_escape($addon->i18n('template_manager_search_placeholder')) . '" aria-label="' . rex_escape($addon->i18n('template_manager_search_label')) . '" autocomplete="off"></div>';
        $panel .= '<div class="btn-group">';
        $panel .= '<button type="button" class="btn btn-default btn-sm" data-tm-expand><i class="rex-icon fa-angle-double-down"></i> ' . $addon->i18n('template_manager_expand_all') . '</button>';
        $panel .= '<button type="button" class="btn btn-default btn-sm" data-tm-collapse><i class="rex-icon fa-angle-double-up"></i> ' . $addon->i18n('template_manager_collapse_all') . '</button>';
        $panel .= '</div>';
        $panel .= '<span class="tm-toolbar__count" aria-live="polite" data-tm-count></span>';
        $panel .= '</div>';
        $panel .= '<p class="tm-no-results" hidden data-tm-empty><i class="rex-icon fa-info-circle"></i> ' . $addon->i18n('template_manager_no_results') . '</p>';

        $panel .= '<div class="panel-group tm-groups" id="accordion-lang-' . $clang->getId() . '" data-tm-groups data-tm-storage="tm-open-' . $selectedTemplateId . '-' . $selectedDomainId . '-' . $clang->getId() . '">';

        $groupIndex = 0;
        foreach ($templateData['groups'] as $groupKey => $group) {
            // Rechte prüfen: Admin sieht alles, andere nur wenn keine Rollen oder eigene Rolle vorhanden
            $hasAccess = $isAdmin;
            if (!$isAdmin) {
                if (empty($group['roles'])) {
                    // Keine Rollen = für alle sichtbar
                    $hasAccess = true;
                } else {
                    // Prüfen ob User eine der benötigten Rollen hat
                    foreach ($group['roles'] as $role) {
                        if ($user && $user->hasPerm($role)) {
                            $hasAccess = true;
                            break;
                        }
                    }
                }
            }

            if (!$hasAccess) {
                continue; // Gruppe überspringen wenn keine Rechte
            }


            $collapseId = 'collapse-' . $clang->getId() . '-' . $groupIndex;
            $isFirstGroup = 0 === $groupIndex;

            // Status je Gruppe: Anzahl Felder und leere Felder
            $fieldCount = 0;
            $emptyCount = 0;
            foreach ($group['fields'] as $fieldKey) {
                if (!isset($templateData['settings'][$fieldKey])) {
                    continue;
                }
                ++$fieldCount;
                $value = $savedValues[$fieldKey] ?? $templateData['settings'][$fieldKey]['default'];
                if ('' === trim((string) $value)) {
                    ++$emptyCount;
                }
            }

            // Sprungziel für Direktlinks, z. B. …&domain_id=2#tm-group-kontakt
            $groupAnchor = 'tm-group-' . rex_string::normalize((string) $group['name'], '-');

            $panel .= '<div class="panel panel-default tm-group" id="' . rex_escape($groupAnchor) . ($clang->getId() !== rex_clang::getStartId() ? '-' . $clang->getId() : '') . '" data-tm-group>';
            $panel .= '<div class="panel-heading" role="tab">';
            $panel .= '<h4 class="panel-title">';
            // ohne data-parent: mehrere Gruppen dürfen gleichzeitig offen sein
            $panel .= '<a role="button" data-toggle="collapse" ';
            $panel .= 'href="#' . $collapseId . '" aria-expanded="' . ($isFirstGroup ? 'true' : 'false') . '">';
            $panel .= '<i class="rex-icon fa-chevron-down"></i> ';

            // Optional: Font Awesome Icon vor dem Gruppennamen anzeigen
            if (!empty($group['icon'])) {
                // „fa-key“ allein zeigt im Backend nichts an – REDAXO braucht die Klasse rex-icon dazu
                $iconClass = str_contains((string) $group['icon'], 'rex-icon') ? (string) $group['icon'] : 'rex-icon ' . $group['icon'];
                $panel .= '<i class="' . rex_escape($iconClass) . ' tm-group__icon" aria-hidden="true"></i> ';
            }

            $panel .= rex_escape($group['name']);

            // Rollen-Badge anzeigen (nur für Non-Admins zur Info)
            if (!empty($group['roles']) && !$isAdmin) {
                $panel .= ' <small class="label label-info">' . implode(', ', array_map('rex_escape', $group['roles'])) . '</small>';
            }

            $panel .= '<span class="tm-group__meta">' . $addon->i18n('template_manager_group_fields', $fieldCount);
            if ($emptyCount > 0) {
                $panel .= ' · <span class="tm-group__empty">' . $addon->i18n('template_manager_group_empty', $emptyCount) . '</span>';
            }
            $panel .= '</span>';

            $panel .= '</a>';
            $panel .= '</h4>';
            $panel .= '</div>';

            $panel .= '<div id="' . $collapseId . '" class="panel-collapse collapse' . ($isFirstGroup ? ' in' : '') . '">';
            $panel .= '<div class="panel-body"><div class="tm-fields">';

            // Felder dieser Gruppe rendern
            foreach ($group['fields'] as $fieldKey) {
                if (isset($templateData['settings'][$fieldKey])) {
                    $setting = $templateData['settings'][$fieldKey];
                    // Suchtext: Bezeichnung, Schlüssel und Beschreibung
                    $searchText = mb_strtolower(trim(($setting['label'] ?? '') . ' ' . $setting['key'] . ' ' . ($setting['description'] ?? '')));
                    $fieldAnchor = 'tm-field-' . $setting['key'] . ($clang->getId() !== rex_clang::getStartId() ? '-' . $clang->getId() : '');
                    $guard->add($clang->getId(), (string) $setting['key'], (string) ($savedValues[$setting['key']] ?? $setting['default']));
                    $panel .= FieldRendererManager::renderFieldBlock($setting, (string) ($savedValues[$setting['key']] ?? $setting['default']), $clang->getId(), '', ['id' => $fieldAnchor, 'data-tm-field' => $searchText]);
                }
            }

            $panel .= FieldRendererManager::renderColorReset(array_intersect_key($templateData['settings'], array_flip($group['fields'])));
            $panel .= '</div></div>'; // tm-fields, panel-body
            $panel .= '</div>'; // collapse
            $panel .= '</div>'; // panel

            ++$groupIndex;
        }

        $panel .= '</div>'; // panel-group
    } else {
        // Keine Gruppen: Alte Darstellung ohne Akkordeons
        $panel .= '<div class="tm-fields">';
        foreach ($templateData['settings'] as $setting) {
            $guard->add($clang->getId(), (string) $setting['key'], (string) ($savedValues[$setting['key']] ?? $setting['default']));
            $panel .= FieldRendererManager::renderFieldBlock($setting, (string) ($savedValues[$setting['key']] ?? $setting['default']), $clang->getId());
        }
        $panel .= '</div>';
    }

    $panel .= '</div>'; // tab-pane
}

$panel .= '</div>'; // tab-content

// Tab-Navigation für Sprachen aufbauen
$options = '';
foreach ($multiLang ? $clangs : [] as $clang) {
    $options .= '<li><a href="#lang-' . $clang->getId() . '" data-toggle="tab">';
    $options .= rex_escape($clang->getName());
    if ($clang->getId() === rex_clang::getStartId()) {
        $options .= ' <span class="label label-info">Fallback</span>';
    }
    $options .= '</a></li>';
}
$options = '' !== $options ? '<ul class="nav nav-tabs" id="rex-js-template-manager-tabs">' . $options . '</ul>' : '';

// Save-Button
$buttons = '<button class="btn btn-save rex-form-aligned" type="submit" name="save" value="1">';
$buttons .= '<i class="rex-icon rex-icon-save"></i> ' . $addon->i18n('template_manager_save');
$buttons .= '</button>';
$buttons .= '<span class="tm-dirty" data-tm-dirty hidden><i class="rex-icon fa-pencil" aria-hidden="true"></i> <span data-tm-dirty-text></span></span>';

// Formular mit Fragment rendern
$fragment = new rex_fragment();
$fragment->setVar('class', 'edit', false);
$fragment->setVar('title', $addon->i18n('template_manager_settings') . ' <small class="rex-primary-id">' . rex_escape($templateData['name']) . '</small>', false);
$fragment->setVar('options', $options, false);
$fragment->setVar('body', $panel, false);
$fragment->setVar('buttons', $buttons, false);
$formContent = $fragment->parse('core/page/section.php');

// Formular-Wrapper
$formContent = '
<form method="post" class="tm-config-form" data-tm-form data-tm-dirty-one="' . rex_escape($addon->i18n('template_manager_unsaved_one')) . '" data-tm-dirty-many="' . rex_escape($addon->i18n('template_manager_unsaved_many')) . '">
    <input type="hidden" name="template_id" value="' . $selectedTemplateId . '">
    <input type="hidden" name="domain_id" value="' . $selectedDomainId . '">
    ' . $guard->render() . '
    ' . $formContent . '
</form>

<style nonce="' . rex_response::getNonce() . '">
.tm-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; margin: 0 0 14px; }
.tm-toolbar__search { position: relative; flex: 1 1 280px; max-width: 460px; }
.tm-toolbar__search .rex-icon { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); opacity: .6; pointer-events: none; }
.tm-toolbar__search .form-control { padding-left: 32px; }
.tm-toolbar__count { font-size: 13px; opacity: .8; }
.tm-no-results { margin: 0 0 14px; }
.tm-group .panel-title > a { display: flex; align-items: center; gap: 6px; }
.tm-group__icon { width: 1.3em; text-align: center; opacity: .75; }
.tm-group__meta { margin-left: auto; font-size: 12px; font-weight: 400; opacity: .7; white-space: nowrap; }
.tm-group__empty { font-weight: 600; }
.tm-field.tm-field--hit > .form-group { border-left: 3px solid #4b9ad9; padding-left: 10px; }
.tm-field--focus > .form-group { border-left: 3px solid #f0ad4e; padding-left: 10px; animation: tm-focus 1.6s ease-out; }
@keyframes tm-focus { from { background: rgba(240, 173, 78, .25); } to { background: transparent; } }
.tm-config-form .panel-footer { position: sticky; bottom: 0; z-index: 5; box-shadow: 0 -6px 16px rgba(0, 0, 0, .08); }
</style>
<script type="text/javascript" nonce="' . rex_response::getNonce() . '">
jQuery(function($) {
    // Ersten Tab aktiv setzen
    $("#rex-js-template-manager-tabs a:first").tab("show");

    $("[data-tm-groups]").each(function () {
        var $groups = $(this);
        var $pane = $groups.closest(".tab-pane");
        var key = $groups.data("tm-storage");
        var $search = $pane.find("[data-tm-search]");
        var $count = $pane.find("[data-tm-count]");
        var $empty = $pane.find("[data-tm-empty]");
        var store = function () {
            try {
                var open = $groups.find(".panel-collapse.in").map(function () { return this.id; }).get();
                localStorage.setItem(key, JSON.stringify(open));
            } catch (e) {}
        };

        // Direktlink auf ein Feld (#tm-field-…) oder eine Gruppe (#tm-group-…) hat Vorrang,
        // sonst die zuletzt geöffneten Gruppen wiederherstellen
        var hash = location.hash.replace(/[^#\\w-]/g, "");
        var $field = hash.indexOf("#tm-field-") === 0 ? $groups.find(hash) : $();
        var $target = $field.length ? $field.closest("[data-tm-group]") : (hash ? $groups.find(hash) : $());
        var saved = null;
        try { saved = JSON.parse(localStorage.getItem(key) || "null"); } catch (e) {}
        if ($target.length) {
            $groups.find(".panel-collapse").removeClass("in");
            $target.find(".panel-collapse").addClass("in");
            setTimeout(function () {
                ($field.length ? $field[0] : $target[0]).scrollIntoView({ block: $field.length ? "center" : "start" });
                if ($field.length) {
                    $field.addClass("tm-field--focus");
                    $field.find("input, select, textarea").filter(":visible").first().trigger("focus");
                }
            }, 80);
        } else if ($.isArray(saved) && saved.length) {
            $groups.find(".panel-collapse").removeClass("in");
            $.each(saved, function (i, id) { $groups.find("#" + id.replace(/[^\\w-]/g, "")).addClass("in"); });
        }
        $groups.find(".panel-collapse").each(function () {
            $(this).prev(".panel-heading").find("[data-toggle=collapse]").attr("aria-expanded", $(this).hasClass("in") ? "true" : "false");
        });
        $groups.on("shown.bs.collapse hidden.bs.collapse", store);

        $pane.find("[data-tm-expand]").on("click", function () { $groups.find(".panel-collapse").collapse("show"); });
        $pane.find("[data-tm-collapse]").on("click", function () { $groups.find(".panel-collapse").collapse("hide"); });

        // Suche: passende Felder zeigen, Gruppen ohne Treffer ausblenden, Treffer-Gruppen aufklappen
        $search.on("input", function () {
            var q = $.trim($(this).val()).toLowerCase();
            var hits = 0;
            $groups.find("[data-tm-group]").each(function () {
                var $group = $(this);
                var groupName = $group.find(".panel-title").text().toLowerCase();
                var groupMatch = q !== "" && groupName.indexOf(q) !== -1;
                var groupHits = 0;
                $group.find("[data-tm-field]").each(function () {
                    var match = q === "" || groupMatch || String($(this).data("tm-field")).indexOf(q) !== -1;
                    $(this).toggle(match).toggleClass("tm-field--hit", q !== "" && match && !groupMatch);
                    if (match) { groupHits++; }
                });
                $group.toggle(q === "" || groupHits > 0);
                if (q !== "" && groupHits > 0) {
                    $group.find(".panel-collapse").addClass("in");
                }
                hits += q === "" ? 0 : groupHits;
            });
            $empty.prop("hidden", q === "" || hits > 0);
            $count.text(q === "" ? "" : hits + " " + (hits === 1 ? "' . rex_escape($addon->i18n('template_manager_search_hit'), 'js') . '" : "' . rex_escape($addon->i18n('template_manager_search_hits'), 'js') . '"));
        }).on("keydown", function (e) {
            if (e.key === "Escape") { $(this).val("").trigger("input"); }
        });
    });
});
</script>
';

// Template & Domain Auswahl oben, dann Formular
echo $content;
echo $formContent;

