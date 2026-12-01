/**
 * Template Manager: Einstellung im Fenster bearbeiten (Ajax über rex_api, Design wie MediaPlace).
 *
 * Jeder Link mit data-tm-settings="tm_…" (siehe TemplateManager::getSettingsLink()) öffnet die Gruppe
 * dieses Feldes im Overlay – ohne Seitenwechsel. Ohne JavaScript führt der Link zur Einstellungsseite.
 * Optional: data-tm-domain, data-tm-template, data-tm-title, data-tm-reload (Seite nach dem Speichern neu laden).
 */
(function ($) {
    'use strict';
    if (!$) {
        return;
    }

    var overlay = null;
    var lastFocus = null;
    var current = null;

    function api(params) {
        var base = (window.rex && rex.template_manager && rex.template_manager.settings_api) || '';
        return base + (base.indexOf('?') === -1 ? '?' : '&') + $.param(params);
    }

    function build() {
        if (overlay) {
            return overlay;
        }
        overlay = $(
            '<div id="tm-settings-overlay" role="dialog" aria-modal="true" aria-labelledby="tm-so-title" hidden>' +
                '<div class="tm-so-modal">' +
                    '<div class="tm-so-header">' +
                        '<i class="tm-so-icon rex-icon fa-sliders" aria-hidden="true"></i>' +
                        '<div class="tm-so-heading"><h2 id="tm-so-title"></h2><p class="tm-so-sub"></p></div>' +
                        '<a class="tm-so-page" href="#"><i class="rex-icon fa-external-link" aria-hidden="true"></i> Alle Einstellungen</a>' +
                        '<button type="button" class="tm-so-close" aria-label="Schließen"><i class="rex-icon fa-times" aria-hidden="true"></i></button>' +
                    '</div>' +
                    '<form class="tm-so-body" id="tm-so-form" novalidate></form>' +
                    '<div class="tm-so-footer">' +
                        '<span class="tm-so-status" aria-live="polite"></span>' +
                        '<button type="button" class="tm-so-btn tm-so-cancel">Abbrechen</button>' +
                        '<button type="submit" form="tm-so-form" class="tm-so-btn tm-so-save"><i class="rex-icon rex-icon-save" aria-hidden="true"></i> Speichern</button>' +
                    '</div>' +
                '</div>' +
            '</div>'
        ).appendTo(document.body);

        overlay.on('click', function (e) { if (e.target === overlay[0]) { close(); } });
        overlay.find('.tm-so-close, .tm-so-cancel').on('click', close);
        overlay.on('keydown', function (e) {
            if (e.key === 'Escape') {
                close();
            } else if (e.key === 'Tab') {
                // Fokus im Fenster halten
                var $f = overlay.find('a[href], button:not([disabled]), input:not([type=hidden]):not([disabled]), select, textarea').filter(':visible');
                if (!$f.length) { return; }
                if (e.shiftKey && document.activeElement === $f[0]) { e.preventDefault(); $f.last().trigger('focus'); }
                else if (!e.shiftKey && document.activeElement === $f[$f.length - 1]) { e.preventDefault(); $f.first().trigger('focus'); }
            }
        });
        overlay.find('form').on('submit', function (e) {
            e.preventDefault();
            save();
        });
        return overlay;
    }

    function status(text, kind) {
        overlay.find('.tm-so-status').text(text || '').attr('data-kind', kind || '');
    }

    function open(link) {
        var $o = build();
        current = {
            key: link.getAttribute('data-tm-settings'),
            domain: link.getAttribute('data-tm-domain') || '',
            template: link.getAttribute('data-tm-template') || '',
            reload: link.hasAttribute('data-tm-reload'),
            saved: false
        };
        lastFocus = link;
        $o.find('#tm-so-title').text(link.getAttribute('data-tm-title') || link.textContent.trim());
        $o.find('.tm-so-sub').text('');
        $o.find('.tm-so-page').attr('href', link.getAttribute('href'));
        $o.find('form').html('<p class="tm-so-loading"><i class="rex-icon fa-spinner fa-spin" aria-hidden="true"></i> Lädt …</p>');
        $o.find('.tm-so-save').prop('disabled', true);
        status('');
        $o.prop('hidden', false);
        $('body').addClass('tm-so-open');
        $o.find('.tm-so-close').trigger('focus');

        $.getJSON(api({ key: current.key, domain_id: current.domain, template_id: current.template }))
            .done(function (data) {
                $o.find('#tm-so-title').text(data.title || current.key);
                $o.find('.tm-so-sub').text(data.subtitle || '');
                $o.find('.tm-so-icon').attr('class', 'tm-so-icon rex-icon ' + (data.icon ? data.icon.replace(/^rex-icon\s*/, '') : 'fa-sliders'));
                if (data.page_url) { $o.find('.tm-so-page').attr('href', data.page_url); }
                var $form = $o.find('form').html(data.html);
                // Widgets (Medienpool, Linkmap, Selectpicker …) wie bei nachgeladenen Inhalten initialisieren
                $(document).trigger('rex:ready', [$form]);
                $o.find('.tm-so-save').prop('disabled', false);
                var $focus = $form.find('.tm-field--focus');
                if ($focus.length) {
                    $focus[0].scrollIntoView({ block: 'center' });
                    $focus.find('input:not([type=hidden]), select, textarea').filter(':visible').first().trigger('focus');
                }
            })
            .fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Die Einstellung konnte nicht geladen werden.';
                $o.find('form').html('<p class="tm-so-error">' + $('<span>').text(msg).html() + '</p>');
            });
    }

    function save() {
        var $o = overlay;
        var data = new FormData($o.find('form')[0]);
        var $btn = $o.find('.tm-so-save').prop('disabled', true);
        status('Speichert …');
        $.ajax({
            url: api({ key: current.key, domain_id: current.domain, template_id: current.template }),
            method: 'POST',
            data: data,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (res) {
            current.saved = true;
            if (res.warning) {
                // Hinweis stehen lassen; der angezeigte Stand ist überholt, daher nicht erneut speichern
                status((res.message || 'Gespeichert') + '. ' + res.warning, 'success');
                return;
            }
            status(res.message || 'Gespeichert', 'success');
            setTimeout(close, 700);
        }).fail(function (xhr) {
            status((xhr.responseJSON && xhr.responseJSON.error) || 'Speichern fehlgeschlagen', 'error');
            $btn.prop('disabled', false);
        });
    }

    function close() {
        if (!overlay || overlay.prop('hidden')) {
            return;
        }
        overlay.prop('hidden', true);
        overlay.find('form').empty();
        $('body').removeClass('tm-so-open');
        if (current && current.saved && current.reload) {
            window.location.reload();
            return;
        }
        if (lastFocus) { lastFocus.focus(); }
    }

    $(document).on('click', '[data-tm-settings]', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1 || !(window.rex && rex.template_manager)) {
            return; // neuer Tab / ohne API: normale Einstellungsseite
        }
        e.preventDefault();
        open(this);
    });
})(window.jQuery);

/**
 * Template Manager: Einstellungsseiten sicherer bedienen
 *  - „Standard wiederherstellen“ (.tm-reset) erscheint nur, solange ein Feld vom Standard abweicht
 *  - geänderte, noch nicht gespeicherte Felder werden markiert, die Speicherleiste zählt sie mit
 *  - Warnung beim Verlassen der Seite mit ungespeicherten Änderungen
 * Gilt für Formulare mit data-tm-form (Einstellungen, globale Werte); „Standard wiederherstellen“ auch im Fenster.
 */
(function ($) {
    'use strict';
    if (!$) {
        return;
    }

    // Eingabefeld eines Blocks, das den Wert trägt (Checkbox: die sichtbare, nicht das versteckte „0“)
    function control($field) {
        return $field.find(':input[name^="settings["]').not('[type=hidden], [readonly]').first();
    }

    function currentValue($input) {
        if ($input.is(':checkbox')) {
            return $input.prop('checked') ? '1' : '';
        }
        var v = $input.val();
        return v === null ? '' : String(v);
    }

    function syncReset($field) {
        var $reset = $field.children('.tm-reset');
        var $input = control($field);
        if ($reset.length && $input.length) {
            $reset.prop('hidden', currentValue($input) === String($reset.attr('data-tm-reset')));
        }
        syncColor($field);
        syncColorReset($field.parent());
    }

    // Farbfeld: Hex-Text und gewählter Vorschlag folgen dem Farbwähler
    function syncColor($field) {
        var $color = $field.find('.tm-color');
        if (!$color.length) { return; }
        var value = String($color.find('.tm-color__input').val()).toLowerCase();
        var $hex = $color.find('.tm-color__hex');
        if ($hex[0] !== document.activeElement) { $hex.val(value); }
        $color.find('.tm-color__preset').each(function () {
            var on = this.getAttribute('data-tm-color') === value;
            this.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    // „Alle Farben auf Standard“: nur zeigen, solange eine Farbe der Gruppe abweicht
    function colorFields($fields) {
        return $fields.children('.tm-field').filter(function () {
            return $(this).find('.tm-color').length || $(this).find('.tm-reset').attr('data-tm-reset') && /^#[0-9a-f]{3,8}$/i.test($(this).find('.tm-reset').attr('data-tm-reset'));
        });
    }

    function syncColorReset($fields) {
        $fields.children('[data-tm-color-reset]').prop('hidden', !colorFields($fields).children('.tm-reset').not('[hidden]').length);
    }

    function setColor($color, value) {
        $color.find('.tm-color__input').val(value).trigger('input').trigger('change');
    }

    $(document).on('click', '.tm-color__preset', function () {
        setColor($(this).closest('.tm-color'), this.getAttribute('data-tm-color'));
    });

    $(document).on('input', '.tm-color__hex', function () {
        var v = this.value.trim().replace(/^#?/, '#');
        if (/^#[0-9a-f]{6}$/i.test(v)) { setColor($(this).closest('.tm-color'), v.toLowerCase()); }
    });

    $(document).on('change blur', '.tm-color__hex', function () {
        var v = this.value.trim().replace(/^#?/, '#');
        if (/^#[0-9a-f]{3}$/i.test(v)) { v = v.replace(/[0-9a-f]/gi, '$&$&'); setColor($(this).closest('.tm-color'), v.toLowerCase()); }
        // Ungültige Eingabe: zurück auf die gewählte Farbe
        this.value = String($(this).siblings('.tm-color__input').val()).toLowerCase();
    });

    $(document).on('click', '[data-tm-color-reset] button', function () {
        var $fields = $(this).closest('.tm-fields');
        colorFields($fields).children('.tm-reset').not('[hidden]').find('.tm-reset__btn').each(function () { $(this).trigger('click'); });
        syncColorReset($fields);
        $fields.find('.tm-color__input').first().trigger('focus');
    });

    $(document).on('click', '.tm-reset__btn', function () {
        var $field = $(this).closest('.tm-field');
        var $input = control($field);
        var value = String($field.children('.tm-reset').attr('data-tm-reset'));
        if ($input.is(':checkbox')) {
            $input.prop('checked', value === '1');
        } else {
            $input.val(value);
            if ($input.hasClass('selectpicker') && $.fn.selectpicker) {
                $input.selectpicker('refresh');
            }
        }
        $input.trigger('input').trigger('change');
        syncReset($field);
        $input.trigger('focus');
    });

    $(document).on('input change', '.tm-field', function () {
        syncReset($(this));
    });

    // Ungespeicherte Änderungen je Formular
    function initForm(form) {
        var $form = $(form);
        if ($form.data('tmDirtyInit')) {
            return;
        }
        $form.data('tmDirtyInit', true);
        var $status = $form.find('[data-tm-dirty]');
        var $text = $status.find('[data-tm-dirty-text]');
        var snapshot = function ($field) { return $field.find(':input').serialize(); };
        var submitting = false;
        var count = 0;

        var check = function () {
            count = 0;
            $form.find('.tm-field').each(function () {
                var $field = $(this);
                var dirty = $field.data('tmInitial') !== undefined && snapshot($field) !== $field.data('tmInitial');
                $field.toggleClass('tm-field--dirty', dirty);
                if (dirty) { count++; }
            });
            $status.prop('hidden', count === 0);
            $text.text(count === 1 ? $form.data('tm-dirty-one') : String($form.data('tm-dirty-many')).replace('{0}', count));
        };

        // Ausgangszustand erst nach dem Aufbau der Widgets (Selectpicker, Öffnungszeiten …) merken
        setTimeout(function () {
            $form.find('.tm-field').each(function () {
                $(this).data('tmInitial', snapshot($(this)));
                syncReset($(this));
            });
            $form.on('input change keyup click', function () { setTimeout(check, 0); });
            // Widgets ändern versteckte Felder teils ohne Ereignis – regelmäßig nachsehen
            setInterval(check, 1500);
        }, 400);

        $form.on('submit', function () {
            submitting = true;
            // Nicht bearbeitete Felder melden: Der Server behält dann neuere Werte aus anderen Tabs
            check();
            var untouched = [];
            $form.find('.tm-field').each(function () {
                var $field = $(this);
                if ($field.data('tmInitial') === undefined || $field.hasClass('tm-field--dirty')) { return; }
                var m = /^settings\[(\d+)\]\[([^\]]+)\]/.exec($field.find(':input[name^="settings["]').first().attr('name') || '');
                if (m) { untouched.push(m[1] + '.' + m[2]); }
            });
            $form.find('input[name=tm_untouched]').remove();
            $('<input type="hidden" name="tm_untouched">').val(JSON.stringify(untouched)).appendTo($form);
        });
        $(window).on('beforeunload', function (e) {
            if (!submitting && count > 0) {
                e.preventDefault();
                e.returnValue = '';
                return '';
            }
        });
    }

    $(document).on('rex:ready', function () {
        $('.tm-field').has('.tm-color').each(function () { syncReset($(this)); });
        $('form[data-tm-form]').each(function () { initForm(this); });
    });
    $(function () {
        $('form[data-tm-form]').each(function () { initForm(this); });
    });
})(window.jQuery);
