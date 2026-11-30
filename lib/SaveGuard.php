<?php

namespace FriendsOfRedaxo\TemplateManager;

use rex_i18n;

/**
 * Schutz vor verlorenen Änderungen: Das Formular überträgt immer alle Felder. Ist dieselbe Seite
 * noch in einem anderen Tab (oder bei einer anderen Person) offen, würde deren veralteter Stand
 * neuere Werte überschreiben.
 *
 * Das Formular bringt deshalb je Feld die Prüfsumme des angezeigten Werts mit. Hat sich der
 * gespeicherte Wert seitdem geändert, bleibt er erhalten, sofern das Feld nicht selbst bearbeitet
 * wurde. Wurde es an beiden Stellen bearbeitet, gilt die letzte Eingabe – mit Hinweis.
 */
final class SaveGuard
{
    /** @var array<string, string> Prüfsummen der angezeigten Werte ("<clang>.<key>" => Summe) */
    private array $base = [];

    public function add(int $clangId, string $key, string $value): void
    {
        $this->base[$clangId . '.' . $key] = self::hash($value);
    }

    /** Verstecktes Feld für das Formular (ein einziges Feld – schont max_input_vars) */
    public function render(): string
    {
        return '<input type="hidden" name="tm_base" value="' . rex_escape((string) json_encode($this->base)) . '">';
    }

    /**
     * @param array<int|string, mixed> $posted Eingaben einer Sprache (key => Wert)
     * @param array<string, mixed> $current Gespeicherter Stand dieser Sprache, vor dem Speichern gelesen
     * @param array<array-key, mixed> $base Prüfsummen aus dem Formular
     * @param array<array-key, mixed> $untouched nicht bearbeitete Felder ("<clang>.<key>")
     * @return array{values: array<int|string, mixed>, kept: list<string>, overwritten: array<string, string>}
     */
    public static function filter(int $clangId, array $posted, array $current, array $base, array $untouched = []): array
    {
        $kept = [];
        $overwritten = [];
        foreach ($posted as $key => $value) {
            $id = $clangId . '.' . $key;
            $now = $current[$key] ?? null;
            // ohne Prüfsumme (z. B. alter Stand des Formulars) wie bisher speichern
            if (!is_string($base[$id] ?? null) || !is_scalar($now) || self::hash((string) $now) === $base[$id]) {
                continue;
            }
            $new = self::hash(is_array($value) ? implode(',', $value) : (string) $value);
            if ($new === self::hash((string) $now)) {
                continue;
            }
            if ($new === $base[$id] || in_array($id, $untouched, true)) {
                unset($posted[$key]);
                $kept[] = (string) $key;
            } else {
                $overwritten[(string) $key] = (string) $now;
            }
        }
        return ['values' => $posted, 'kept' => $kept, 'overwritten' => $overwritten];
    }

    /**
     * Prüfsummen bzw. Liste aus dem abgeschickten Formular.
     *
     * @return array<array-key, mixed>
     */
    public static function fromRequest(string $name): array
    {
        $data = json_decode((string) rex_post($name, 'string', ''), true);
        return is_array($data) ? $data : [];
    }

    /**
     * Hinweistexte (unmaskiert).
     *
     * @param list<string> $kept Bezeichnungen
     * @param array<string, string> $overwritten Bezeichnung => vorheriger Wert
     * @return list<string>
     */
    public static function messages(array $kept, array $overwritten): array
    {
        $out = [];
        if ([] !== $kept) {
            $out[] = rex_i18n::rawMsg('template_manager_guard_kept', implode(', ', $kept));
        }
        foreach ($overwritten as $label => $old) {
            $old = mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $old)), 0, 120, '…');
            $out[] = rex_i18n::rawMsg('template_manager_guard_overwritten', $label, '' === $old ? '–' : $old);
        }
        return $out;
    }

    private static function hash(string $value): string
    {
        return md5(str_replace(["\r\n", "\r"], "\n", $value));
    }
}
