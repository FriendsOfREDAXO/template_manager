<?php

namespace FriendsOfRedaxo\TemplateManager;

/**
 * Helper-Klasse für die Frontend-Ausgabe von Öffnungszeiten
 * 
 * Ermöglicht individuelle Gestaltung und Übersetzung der Öffnungszeiten.
 * 
 * Beispiel:
 * ```php
 * use FriendsOfRedaxo\TemplateManager\OpeningHoursHelper;
 * use FriendsOfRedaxo\TemplateManager\TemplateManager;
 * 
 * $helper = new OpeningHoursHelper(TemplateManager::get('tm_opening_hours'));
 * 
 * // Reguläre Zeiten als Array
 * foreach ($helper->getRegular() as $day) {
 *     echo $day['label'] . ': ' . $day['formatted'];
 * }
 * 
 * // Prüfen ob gerade geöffnet
 * if ($helper->isOpenNow()) {
 *     echo 'Wir haben geöffnet!';
 * }
 * ```
 */
class OpeningHoursHelper
{
    /**
     * @var array<string, mixed>
     */
    private array $data = [];
    private string $locale = 'de';

    /** Bezugszeitpunkt für alle Berechnungen (null = jetzt), siehe setNow() */
    private ?\DateTimeImmutable $now = null;

    /** Ab wie vielen Minuten vor Schluss „schließt bald“ gilt, siehe setClosingSoonMinutes() */
    private int $closingSoonMinutes = 30;
    
    /**
     * Übersetzbare Texte (können überschrieben werden)
     * 
     * @var array<string, array<string, array<string, string>>>
     */
    private array $translations = [
        'de' => [
            'weekdays' => [
                'monday' => 'Montag',
                'tuesday' => 'Dienstag',
                'wednesday' => 'Mittwoch',
                'thursday' => 'Donnerstag',
                'friday' => 'Freitag',
                'saturday' => 'Samstag',
                'sunday' => 'Sonntag',
            ],
            'weekdays_short' => [
                'monday' => 'Mo',
                'tuesday' => 'Di',
                'wednesday' => 'Mi',
                'thursday' => 'Do',
                'friday' => 'Fr',
                'saturday' => 'Sa',
                'sunday' => 'So',
            ],
            'status' => [
                'closed' => 'Geschlossen',
                'open_24h' => '24 Stunden geöffnet',
                'open' => 'Geöffnet',
            ],
            'labels' => [
                'today' => 'heute',
                'opening_hours' => 'Öffnungszeiten',
                'special_hours' => 'Sonderöffnungszeiten',
                'we_are_open' => 'Wir haben geöffnet',
                'we_are_closed' => 'Wir haben geschlossen',
                'opens_at' => 'Öffnet um',
                'closes_at' => 'Schließt um',
                'time_suffix' => 'Uhr',
                'opens_today_at' => 'Öffnet heute um',
                'opens_tomorrow_at' => 'Öffnet morgen um',
                'opens_on_at' => 'Öffnet {day} um',
                'until' => 'bis',
                'then_again_from' => 'danach wieder ab',
                'open_all_day' => 'durchgehend geöffnet',
                'and' => 'und',
            ],
        ],
        'en' => [
            'weekdays' => [
                'monday' => 'Monday',
                'tuesday' => 'Tuesday',
                'wednesday' => 'Wednesday',
                'thursday' => 'Thursday',
                'friday' => 'Friday',
                'saturday' => 'Saturday',
                'sunday' => 'Sunday',
            ],
            'weekdays_short' => [
                'monday' => 'Mon',
                'tuesday' => 'Tue',
                'wednesday' => 'Wed',
                'thursday' => 'Thu',
                'friday' => 'Fri',
                'saturday' => 'Sat',
                'sunday' => 'Sun',
            ],
            'status' => [
                'closed' => 'Closed',
                'open_24h' => 'Open 24 hours',
                'open' => 'Open',
            ],
            'labels' => [
                'today' => 'today',
                'opening_hours' => 'Opening Hours',
                'special_hours' => 'Special Hours',
                'we_are_open' => 'We are open',
                'we_are_closed' => 'We are closed',
                'opens_at' => 'Opens at',
                'closes_at' => 'Closes at',
                'time_suffix' => '',
                'opens_today_at' => 'Opens today at',
                'opens_tomorrow_at' => 'Opens tomorrow at',
                'opens_on_at' => 'Opens {day} at',
                'until' => 'until',
                'then_again_from' => 'reopens at',
                'open_all_day' => 'open all day',
                'and' => 'and',
            ],
        ],
    ];
    
    /**
     * Wochentag-Keys in korrekter Reihenfolge
     */
    private const WEEKDAY_ORDER = [
        'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'
    ];
    
    /**
     * Constructor
     * 
     * @param string|null $json JSON-String aus TemplateManager::get()
     * @param string $locale Sprache für Übersetzungen ('de', 'en' oder eigene)
     */
    public function __construct(?string $json, string $locale = 'de')
    {
        $this->locale = $locale;
        
        if (!empty($json)) {
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                $this->data = $decoded;
            }
        }
    }
    
    /**
     * Bezugszeitpunkt setzen – z. B. für eine Vorschau („Wie sieht es am 24.12. um 15 Uhr aus?“) oder Tests.
     * Alle Methoden (Status, heute, Woche, kommende Sonderzeiten) rechnen dann mit diesem Zeitpunkt.
     *
     * @param \DateTimeInterface|null $now null = wieder die aktuelle Zeit
     */
    public function setNow(?\DateTimeInterface $now): self
    {
        $this->now = null === $now ? null : \DateTimeImmutable::createFromInterface($now);
        return $this;
    }

    /** Bezugszeitpunkt (siehe setNow()) */
    public function getNow(): \DateTimeImmutable
    {
        return $this->now ?? new \DateTimeImmutable();
    }

    /** Ab wie vielen Minuten vor Schluss getCurrentStatus() „closing_soon“ meldet (Standard 30, 0 = nie) */
    public function setClosingSoonMinutes(int $minutes): self
    {
        $this->closingSoonMinutes = max(0, $minutes);
        return $this;
    }

    /**
     * Eigene Übersetzungen setzen
     * 
     * @param string $locale Sprach-Key
     * @param array<string, mixed> $translations Übersetzungs-Array (siehe $this->translations für Struktur)
     * @return self
     */
    public function setTranslations(string $locale, array $translations): self
    {
        $this->translations[$locale] = array_replace_recursive(
            $this->translations[$this->locale] ?? $this->translations['de'],
            $translations
        );
        $this->locale = $locale;
        return $this;
    }
    
    /**
     * Sprache ändern
     * 
     * @param string $locale Sprach-Key
     * @return self
     */
    public function setLocale(string $locale): self
    {
        $this->locale = $locale;
        return $this;
    }
    
    /**
     * Übersetzung abrufen
     * 
     * @param string $key Punkt-separierter Key (z.B. 'weekdays.monday', 'status.closed')
     * @param string|null $fallback Fallback-Wert
     * @return string
     */
    public function translate(string $key, ?string $fallback = null): string
    {
        $translations = $this->translations[$this->locale] ?? $this->translations['de'];
        $parts = explode('.', $key);
        
        $value = $translations;
        foreach ($parts as $part) {
            if (!is_array($value) || !isset($value[$part])) {
                return $fallback ?? $key;
            }
            $value = $value[$part];
        }
        
        return is_string($value) ? $value : ($fallback ?? $key);
    }
    
    /**
     * Prüft ob Daten vorhanden sind
     * 
     * @return bool
     */
    public function hasData(): bool
    {
        return !empty($this->data) && isset($this->data['regular']);
    }
    
    /**
     * Hinweis-Text abrufen (z.B. "Weitere Termine nach Absprache")
     * 
     * @return string|null
     */
    public function getNote(): ?string
    {
        $note = $this->data['note'] ?? null;
        return !empty($note) ? $note : null;
    }
    
    /**
     * Prüft ob ein Hinweis-Text vorhanden ist
     * 
     * @return bool
     */
    public function hasNote(): bool
    {
        return !empty($this->data['note']);
    }
    
    /**
     * Reguläre Öffnungszeiten als Array
     * 
     * @param bool $shortLabels Kurze Wochentag-Namen verwenden
     * @return array<string, array<string, mixed>> Array mit Wochentagen und deren Daten
     */
    public function getRegular(bool $shortLabels = false): array
    {
        if (!$this->hasData()) {
            return [];
        }
        
        $result = [];
        $todayKey = $this->getTodayKey();
        $labelKey = $shortLabels ? 'weekdays_short' : 'weekdays';
        
        foreach (self::WEEKDAY_ORDER as $dayKey) {
            $dayData = $this->data['regular'][$dayKey] ?? ['status' => 'closed', 'times' => []];
            $status = $dayData['status'] ?? 'closed';
            $times = $dayData['times'] ?? [];
            $isToday = ($dayKey === $todayKey);
            
            $result[$dayKey] = [
                'key' => $dayKey,
                'label' => $this->translate($labelKey . '.' . $dayKey),
                'label_short' => $this->translate('weekdays_short.' . $dayKey),
                'label_full' => $this->translate('weekdays.' . $dayKey),
                'status' => $status,
                'status_label' => $this->getStatusLabel($status),
                'is_today' => $isToday,
                'is_open' => $status === 'open' || $status === '24h',
                'is_closed' => $status === 'closed',
                'is_24h' => $status === '24h',
                'times' => $times,
                'times_formatted' => $this->formatTimeSlots($times),
                'formatted' => $this->formatDayStatus($status, $times),
            ];
        }
        
        return $result;
    }
    
    /**
     * Reguläre Öffnungszeiten gruppiert nach gleichen Zeiten
     * 
     * Aufeinanderfolgende Tage mit identischen Zeiten werden zusammengefasst.
     * Beispiel: "Mo - Fr: 09:00 - 18:00" statt einzelner Tage.
     * 
     * @return list<array<string, mixed>>
     */
    public function getRegularGrouped(): array
    {
        if (!$this->hasData()) {
            return [];
        }
        
        $regular = $this->getRegular();
        $groups = [];
        $currentGroup = null;
        
        foreach (self::WEEKDAY_ORDER as $dayKey) {
            $day = $regular[$dayKey];
            // Signatur für Vergleich: Status + Zeiten
            $signature = $day['status'] . '|' . json_encode($day['times']);
            
            if ($currentGroup === null || $currentGroup['signature'] !== $signature) {
                // Neue Gruppe starten
                if ($currentGroup !== null) {
                    $groups[] = $this->finalizeGroup($currentGroup);
                }
                $currentGroup = [
                    'signature' => $signature,
                    'days' => [$dayKey],
                    'first_day' => $day,
                    'last_day' => $day,
                    'contains_today' => $day['is_today'],
                ];
            } else {
                // Zur aktuellen Gruppe hinzufügen
                $currentGroup['days'][] = $dayKey;
                $currentGroup['last_day'] = $day;
                if ($day['is_today']) {
                    $currentGroup['contains_today'] = true;
                }
            }
        }
        
        // Letzte Gruppe abschließen
        $groups[] = $this->finalizeGroup($currentGroup);
        
        return $groups;
    }
    
    /**
     * Gruppe finalisieren und Label erstellen
     * 
     * @param array<string, mixed> $group Gruppen-Daten
     * @return array<string, mixed> Finalisierte Gruppe
     */
    private function finalizeGroup(array $group): array
    {
        $firstDay = $group['first_day'];
        $lastDay = $group['last_day'];
        $dayCount = count($group['days']);
        
        // Label erstellen
        if ($dayCount === 1) {
            // Einzelner Tag
            $label = $firstDay['label_short'];
            $labelFull = $firstDay['label_full'];
        } elseif ($dayCount === 2) {
            // Zwei Tage: "Mo + Di" oder "Mo, Di"
            $label = $firstDay['label_short'] . ', ' . $lastDay['label_short'];
            $labelFull = $firstDay['label_full'] . ', ' . $lastDay['label_full'];
        } else {
            // Bereich: "Mo - Fr"
            $label = $firstDay['label_short'] . ' - ' . $lastDay['label_short'];
            $labelFull = $firstDay['label_full'] . ' - ' . $lastDay['label_full'];
        }
        
        return [
            'label' => $label,
            'label_full' => $labelFull,
            'days' => $group['days'],
            'day_count' => $dayCount,
            'status' => $firstDay['status'],
            'status_label' => $firstDay['status_label'],
            'is_open' => $firstDay['is_open'],
            'is_closed' => $firstDay['is_closed'],
            'is_24h' => $firstDay['is_24h'],
            'times' => $firstDay['times'],
            'times_formatted' => $firstDay['times_formatted'],
            'formatted' => $firstDay['formatted'],
            'contains_today' => $group['contains_today'],
        ];
    }
    
    /**
     * Sonderöffnungszeiten als Array
     * 
     * @param int|null $limit Maximale Anzahl (null = alle)
     * @param bool $futureOnly Nur zukünftige Termine
     * @return list<array<string, mixed>>
     */
    public function getSpecial(?int $limit = null, bool $futureOnly = false): array
    {
        if (!$this->hasData() || empty($this->data['special'])) {
            return [];
        }
        
        $result = [];
        $today = $this->getNow()->format('Y-m-d');

        foreach ($this->data['special'] as $entry) {
            $date = $entry['date'] ?? '';
            $status = $entry['status'] ?? 'closed';
            $times = $entry['times'] ?? [];

            // Für bewegliche Feiertage (easter+X) Datum berechnen
            $actualDate = $this->resolveDate($date);
            // Zeitraum (date bis date_end), sonst einzelner Tag
            $endDate = $this->resolveEndDate($entry, $actualDate);
            // Jährlicher Zeitraum über Silvester, der im Vorjahr begonnen hat und noch läuft
            if (null !== $endDate && $this->isYearly($entry)) {
                $previousStart = $this->resolveDate($date, (int) $this->getNow()->format('Y') - 1);
                $previousEnd = $this->resolveEndDate($entry, $previousStart);
                if (null !== $previousEnd && $previousEnd >= $today) {
                    [$actualDate, $endDate] = [$previousStart, $previousEnd];
                }
            }
            $isRange = null !== $endDate && $endDate !== $actualDate;

            // Filter: nur zukünftige (laufende Zeiträume bleiben sichtbar)
            if ($futureOnly && $actualDate && ($endDate ?? $actualDate) < $today) {
                continue;
            }

            $dateFormatted = $actualDate ? $this->formatDate($actualDate) : $date;
            if ($isRange) {
                $dateFormatted = $this->formatDateRange((string) $actualDate, $endDate);
            }

            $result[] = [
                'date' => $date,
                'date_resolved' => $actualDate,
                'date_end' => $isRange ? (string) ($entry['date_end'] ?? '') : '',
                'date_end_resolved' => $isRange ? $endDate : $actualDate,
                'is_range' => $isRange,
                'is_current' => null !== $actualDate && $actualDate <= $today && ($endDate ?? $actualDate) >= $today,
                'date_formatted' => $dateFormatted,
                'name' => $entry['name'] ?? '',
                'display_name' => !empty($entry['name']) ? $entry['name'] : $dateFormatted,
                'status' => $status,
                'status_label' => $this->getStatusLabel($status),
                'is_holiday' => $entry['holiday'] ?? false,
                'is_open' => $status === 'open',
                'is_closed' => $status === 'closed',
                'times' => $times,
                'times_formatted' => $this->formatTimeSlots($times),
                'formatted' => $this->formatDayStatus($status, $times),
            ];
        }
        
        // Nach Datum sortieren
        usort($result, function ($a, $b) {
            return strcmp($a['date_resolved'] ?? $a['date'], $b['date_resolved'] ?? $b['date']);
        });
        
        // Limit anwenden
        if ($limit !== null && $limit > 0) {
            $result = array_slice($result, 0, $limit);
        }
        
        return $result;
    }
    
    /**
     * Heutigen Tag mit Status
     * @return array<string, mixed>|null
     */
    public function getToday(): ?array
    {
        $regular = $this->getRegular();
        $todayKey = $this->getTodayKey();
        
        return $regular[$todayKey] ?? null;
    }
    
    /**
     * Prüft ob aktuell geöffnet ist
     * 
     * Berücksichtigt:
     * - Reguläre Öffnungszeiten des aktuellen Tages
     * - Aktuelle Uhrzeit
     * - Sonderöffnungszeiten für heute
     * 
     * @return bool
     */
    public function isOpenNow(): bool
    {
        if (!$this->hasData()) {
            return false;
        }

        // Sonderzeiten (einzelne Tage und Zeiträume) haben Vorrang vor den regulären Zeiten
        [$status, $times] = $this->getDayRule($this->getNow());

        if ($status === 'closed') {
            return false;
        }

        if ($status === '24h') {
            return true;
        }

        return $this->isTimeInSlots($this->getNow()->format('H:i'), $times);
    }

    /**
     * Öffnungszeiten eines bestimmten Tages – Sonderzeit (einzelner Tag oder Zeitraum) hat Vorrang.
     *
     * @param \DateTimeInterface|null $day Tag (Standard: heute)
     * @return array{date: string, key: string, label: string, status: string, status_label: string, is_open: bool, is_closed: bool, is_24h: bool, is_special: bool, special_name: string, times: array<int, array<string, string>>, times_formatted: string, formatted: string}
     */
    public function getForDate(?\DateTimeInterface $day = null): array
    {
        $day ??= $this->getNow();
        [$status, $times, $special] = $this->getDayRule($day) + [2 => null];
        $key = strtolower($day->format('l'));

        return [
            'date' => $day->format('Y-m-d'),
            'key' => $key,
            'label' => $this->translate('weekdays.' . $key),
            'status' => $status,
            'status_label' => $this->getStatusLabel($status),
            'is_open' => $status === 'open' || $status === '24h',
            'is_closed' => $status === 'closed',
            'is_24h' => $status === '24h',
            'is_special' => null !== $special,
            'special_name' => (string) ($special['name'] ?? ''),
            'times' => 'open' === $status ? $times : [],
            'times_formatted' => 'open' === $status ? $this->formatTimeSlots($times) : '',
            'formatted' => $this->formatDayStatus($status, $times),
        ];
    }

    /**
     * Aktuellen Status als Array (für Anzeige "Jetzt geöffnet/geschlossen")
     * @return array<string, mixed>
     */
    public function getCurrentStatus(): array
    {
        $isOpen = $this->isOpenNow();
        $today = $this->getForDate();
        $currentTime = $this->getNow()->format('H:i');

        $result = [
            'is_open' => $isOpen,
            'label' => $isOpen
                ? $this->translate('labels.we_are_open')
                : $this->translate('labels.we_are_closed'),
            'today' => $this->getToday(),
            'today_effective' => $today,
            'next_change' => null,
            'next_change_label' => null,
        ];

        // Nächste Statusänderung berechnen (mit den heute gültigen Zeiten, auch bei Sonderzeiten)
        if ($today['status'] === 'open') {
            foreach ($today['times'] as $slot) {
                if ($isOpen && $currentTime >= $slot['open'] && $currentTime < $this->closeTime($slot)) {
                    $result['next_change'] = $slot['close'];
                    $result['next_change_label'] = $this->translate('labels.closes_at') . ' ' . $slot['close'];
                    if ($this->translate('labels.time_suffix')) {
                        $result['next_change_label'] .= ' ' . $this->translate('labels.time_suffix');
                    }
                    break;
                } elseif (!$isOpen && $currentTime < $slot['open']) {
                    $result['next_change'] = $slot['open'];
                    $result['next_change_label'] = $this->translate('labels.opens_at') . ' ' . $slot['open'];
                    if ($this->translate('labels.time_suffix')) {
                        $result['next_change_label'] .= ' ' . $this->translate('labels.time_suffix');
                    }
                    break;
                }
            }
        }
        
        // Geschlossen und heute keine weitere Öffnung: nächste Öffnung an den Folgetagen
        if (!$isOpen) {
            $next = $this->getNextOpening();
            $result['next_opening'] = $next;
            if (null === $result['next_change'] && null !== $next) {
                $result['next_change'] = $next['time'];
                $result['next_change_label'] = $next['label'];
            }
        }

        // Sondertag: Grund für den Status (Name der Sonderzeit, z. B. „Betriebsferien“)
        $result['is_special'] = $today['is_special'];
        $result['reason'] = $today['is_special'] ? $today['special_name'] : '';

        // Geöffnet: bis wann, ob gleich Schluss ist und ob es nach einer Pause weitergeht
        $result['closes_at'] = null;
        $result['reopens_at'] = null;
        $result['closing_soon'] = false;
        $result['detail_label'] = (string) ($result['next_change_label'] ?? '');
        if ($isOpen && $today['is_24h']) {
            $result['detail_label'] = $this->translate('labels.open_all_day');
        } elseif ($isOpen) {
            $slots = $today['times'];
            usort($slots, static fn ($a, $b) => strcmp((string) ($a['open'] ?? ''), (string) ($b['open'] ?? '')));
            foreach ($slots as $i => $slot) {
                $close = $this->closeTime($slot);
                if ('' === ($slot['open'] ?? '') || $currentTime < $slot['open'] || $currentTime >= $close) {
                    continue;
                }
                $result['closes_at'] = $slot['close'];
                $result['reopens_at'] = $slots[$i + 1]['open'] ?? null;
                $closeAt = '24:00' === $close ? $this->getNow()->setTime(0, 0)->modify('+1 day') : $this->getNow()->setTime(...array_map('intval', explode(':', $close)));
                $minutesLeft = (int) floor(($closeAt->getTimestamp() - $this->getNow()->getTimestamp()) / 60);
                $result['closing_soon'] = $this->closingSoonMinutes > 0 && $minutesLeft <= $this->closingSoonMinutes;
                $result['detail_label'] = $this->translate('labels.until') . ' ' . $this->withSuffix($slot['close'])
                    . (null !== $result['reopens_at'] ? ', ' . $this->translate('labels.then_again_from') . ' ' . $this->withSuffix((string) $result['reopens_at']) : '');
                break;
            }
        }

        return $result;
    }

    /**
     * Eine Woche (Montag bis Sonntag) mit den tatsächlich gültigen Zeiten – Sonderzeiten, Feiertage und
     * Zeiträume (Betriebsferien) sind eingerechnet, heute ist markiert.
     *
     * @param \DateTimeInterface|null $date ein Tag der gewünschten Woche (Standard: Bezugszeitpunkt)
     * @return list<array<string, mixed>> je Tag wie getForDate(), dazu label_short und is_today
     */
    public function getWeek(?\DateTimeInterface $date = null): array
    {
        if (!$this->hasData()) {
            return [];
        }
        $day = \DateTimeImmutable::createFromInterface($date ?? $this->getNow())->setTime(0, 0);
        $monday = $day->modify('-' . ((int) $day->format('N') - 1) . ' days');
        $today = $this->getNow()->format('Y-m-d');
        $week = [];
        for ($i = 0; $i < 7; ++$i) {
            $info = $this->getForDate($monday->modify('+' . $i . ' days'));
            $info['label_short'] = $this->translate('weekdays_short.' . $info['key']);
            $info['is_today'] = $info['date'] === $today;
            $week[] = $info;
        }
        return $week;
    }

    /**
     * Nächstes Vorkommen einer Sonderzeit: feste Daten wie eingetragen, wiederkehrende (MM-DD, Ostern ±)
     * im laufenden oder – wenn schon vorbei – im nächsten Jahr.
     *
     * @param array<string, mixed> $entry Eintrag aus den Sonderzeiten
     * @return array{start: string, end: string, is_recurring: bool, is_past: bool}|null
     */
    public function resolveOccurrence(array $entry, ?\DateTimeInterface $from = null): ?array
    {
        $date = (string) ($entry['date'] ?? '');
        $from = \DateTimeImmutable::createFromInterface($from ?? $this->getNow());
        $today = $from->format('Y-m-d');
        $year = (int) $from->format('Y');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $end = $this->resolveEndDate($entry, $date) ?? $date;
            return ['start' => $date, 'end' => $end, 'is_recurring' => false, 'is_past' => $end < $today];
        }
        // Vorjahr mitprüfen: ein jährlicher Zeitraum kann über Silvester laufen (27.12. – 05.01.)
        foreach ([$year - 1, $year, $year + 1] as $y) {
            $start = $this->resolveDate($date, $y);
            if (null === $start) {
                return null;
            }
            $end = $this->resolveEndDate($entry, $start) ?? $start;
            if ($end >= $today) {
                return ['start' => $start, 'end' => $end, 'is_recurring' => true, 'is_past' => false];
            }
        }
        return null;
    }

    /**
     * Laufende und kommende Sonderzeiten nach Datum – wiederkehrende Feiertage mit ihrem nächsten Termin
     * (nach Weihnachten erscheint also Neujahr des nächsten Jahres).
     *
     * @param int|null $withinDays nur solche, die spätestens in so vielen Tagen beginnen (laufende immer); null = alle
     * @param int|null $limit maximale Anzahl
     * @return list<array<string, mixed>> Felder wie getSpecial(), dazu days_until (0 = heute/laufend)
     */
    public function getUpcomingSpecial(?int $withinDays = null, ?int $limit = null): array
    {
        if (!$this->hasData() || empty($this->data['special'])) {
            return [];
        }
        $now = $this->getNow()->setTime(0, 0);
        $today = $now->format('Y-m-d');
        $until = null === $withinDays ? null : $now->modify('+' . max(0, $withinDays) . ' days')->format('Y-m-d');
        $result = [];
        foreach ($this->data['special'] as $entry) {
            $occ = $this->resolveOccurrence($entry);
            if (null === $occ || $occ['is_past'] || (null !== $until && $occ['start'] > $until)) {
                continue;
            }
            $status = (string) ($entry['status'] ?? 'closed');
            $times = (array) ($entry['times'] ?? []);
            $isRange = $occ['end'] !== $occ['start'];
            $formatted = $isRange ? $this->formatDateRange($occ['start'], $occ['end']) : $this->formatDate($occ['start']);
            $result[] = [
                'date' => (string) ($entry['date'] ?? ''),
                'date_resolved' => $occ['start'],
                'date_end_resolved' => $occ['end'],
                'is_range' => $isRange,
                'is_recurring' => $occ['is_recurring'],
                'is_current' => $occ['start'] <= $today,
                'days_until' => max(0, (int) $now->diff(new \DateTimeImmutable($occ['start']))->format('%r%a')),
                'date_formatted' => $formatted,
                'name' => (string) ($entry['name'] ?? ''),
                'display_name' => '' !== (string) ($entry['name'] ?? '') ? (string) $entry['name'] : $formatted,
                'status' => $status,
                'status_label' => $this->getStatusLabel($status),
                'is_holiday' => (bool) ($entry['holiday'] ?? false),
                'is_open' => 'open' === $status,
                'is_closed' => 'closed' === $status,
                'times' => $times,
                'times_formatted' => $this->formatTimeSlots($times),
                'formatted' => $this->formatDayStatus($status, $times),
            ];
        }
        usort($result, static fn ($a, $b) => strcmp($a['date_resolved'], $b['date_resolved']));
        return null !== $limit && $limit > 0 ? array_slice($result, 0, $limit) : $result;
    }

    /**
     * Kurzfassung der regulären Zeiten: gleiche Zeiten zusammengefasst – auch an Tagen, die nicht
     * aufeinander folgen („Mi + Fr 10:00–18:00“, „Mo–Fr 9:00–17:00, Sa 10:00–14:00“).
     *
     * @param bool $withClosed geschlossene Tage als eigene Gruppe mit ausgeben
     * @return list<array<string, mixed>> label („Mo–Fr“, „Mi + Fr“), label_full, days, status, times, times_formatted, formatted, contains_today
     */
    public function getRegularSummary(bool $withClosed = false): array
    {
        $groups = [];
        foreach (array_values($this->getRegular()) as $index => $day) {
            if ($day['is_closed'] && !$withClosed) {
                continue;
            }
            $signature = $day['status'] . '|' . json_encode($day['times']);
            $groups[$signature] ??= ['first' => $index, 'days' => [], 'day' => $day, 'contains_today' => false];
            $groups[$signature]['days'][$index] = $day;
            $groups[$signature]['contains_today'] = $groups[$signature]['contains_today'] || $day['is_today'];
        }
        $out = [];
        foreach ($groups as $group) {
            // aufeinanderfolgende Tage zu Spannen zusammenziehen
            $runs = [];
            foreach ($group['days'] as $index => $day) {
                $last = count($runs) - 1;
                if ($last >= 0 && $runs[$last]['to'] === $index - 1) {
                    $runs[$last]['to'] = $index;
                    $runs[$last]['days'][] = $day;
                } else {
                    $runs[] = ['from' => $index, 'to' => $index, 'days' => [$day]];
                }
            }
            $short = [];
            $full = [];
            foreach ($runs as $run) {
                $first = $run['days'][0];
                $lastDay = $run['days'][count($run['days']) - 1];
                if (1 === count($run['days'])) {
                    $short[] = $first['label_short'];
                    $full[] = $first['label_full'];
                } elseif (2 === count($run['days'])) {
                    array_push($short, $first['label_short'], $lastDay['label_short']);
                    array_push($full, $first['label_full'], $lastDay['label_full']);
                } else {
                    $short[] = $first['label_short'] . '–' . $lastDay['label_short'];
                    $full[] = $first['label_full'] . ' – ' . $lastDay['label_full'];
                }
            }
            $lastFull = array_pop($full);
            $day = $group['day'];
            $out[] = [
                'label' => implode(' + ', $short),
                'label_full' => ([] !== $full ? implode(', ', $full) . ' ' . $this->translate('labels.and') . ' ' : '') . $lastFull,
                'days' => array_column(array_values($group['days']), 'key'),
                'status' => $day['status'],
                'is_open' => $day['is_open'],
                'is_closed' => $day['is_closed'],
                'is_24h' => $day['is_24h'],
                'times' => $day['times'],
                'times_formatted' => $day['times_formatted'],
                'formatted' => $day['formatted'],
                'contains_today' => $group['contains_today'],
            ];
        }
        return $out;
    }

    /**
     * Öffnungszeiten für Suchmaschinen (schema.org OpeningHoursSpecification): reguläre Zeiten und
     * kommende Sonderzeiten (geschlossen = opens/closes 00:00 mit validFrom/validThrough, wie von Google empfohlen).
     *
     * @param int|null $specialDays Sonderzeiten der nächsten so vielen Tage (null = alle kommenden, 0 = keine)
     * @return list<array<string, string>> für "openingHoursSpecification"
     */
    public function getSchemaOrg(?int $specialDays = 365): array
    {
        if (!$this->hasData()) {
            return [];
        }
        $out = [];
        foreach (self::WEEKDAY_ORDER as $dayKey) {
            $day = $this->data['regular'][$dayKey] ?? ['status' => 'closed'];
            $dayOfWeek = 'https://schema.org/' . ucfirst($dayKey);
            if ('24h' === ($day['status'] ?? '')) {
                $out[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $dayOfWeek, 'opens' => '00:00', 'closes' => '23:59'];
                continue;
            }
            if ('open' !== ($day['status'] ?? '')) {
                continue;
            }
            foreach ((array) ($day['times'] ?? []) as $slot) {
                if (!empty($slot['open']) && !empty($slot['close'])) {
                    $out[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $dayOfWeek, 'opens' => $slot['open'], 'closes' => $slot['close']];
                }
            }
        }
        if (0 !== $specialDays) {
            foreach ($this->getUpcomingSpecial($specialDays) as $special) {
                $validity = ['validFrom' => $special['date_resolved'], 'validThrough' => $special['date_end_resolved']];
                $slots = $special['is_open'] ? array_filter($special['times'], static fn ($t) => !empty($t['open']) && !empty($t['close'])) : [];
                if ([] === $slots) {
                    $out[] = ['@type' => 'OpeningHoursSpecification', 'opens' => '00:00', 'closes' => '00:00'] + $validity;
                    continue;
                }
                foreach ($slots as $slot) {
                    $out[] = ['@type' => 'OpeningHoursSpecification', 'opens' => $slot['open'], 'closes' => $slot['close']] + $validity;
                }
            }
        }
        return $out;
    }

    /**
     * Nächste Öffnung ab jetzt (berücksichtigt Sonderzeiten, Feiertage und 24h-Tage).
     *
     * @param \DateTimeInterface|null $from Zeitpunkt (Standard: jetzt)
     * @param int $maxDays wie viele Tage vorausgeschaut wird
     * @return array{date: string, time: string, weekday: string, is_today: bool, is_tomorrow: bool, label: string}|null
     */
    public function getNextOpening(?\DateTimeInterface $from = null, int $maxDays = 62): ?array
    {
        if (!$this->hasData()) {
            return null;
        }
        $from = \DateTimeImmutable::createFromInterface($from ?? $this->getNow());
        $today = $from->setTime(0, 0);
        for ($i = 0; $i <= $maxDays; ++$i) {
            $day = $today->modify('+' . $i . ' days');
            [$status, $times] = $this->getDayRule($day);
            if ('closed' === $status) {
                continue;
            }
            $slots = '24h' === $status ? [['open' => '00:00']] : $times;
            usort($slots, static fn ($a, $b) => strcmp((string) ($a['open'] ?? ''), (string) ($b['open'] ?? '')));
            foreach ($slots as $slot) {
                $open = (string) ($slot['open'] ?? '');
                if ('' === $open || (0 === $i && $open <= $from->format('H:i'))) {
                    continue;
                }
                $key = strtolower($day->format('l'));
                $weekday = $this->translate('weekdays.' . $key, ucfirst($key));
                $suffix = $this->translate('labels.time_suffix');
                $prefix = match ($i) {
                    0 => $this->translate('labels.opens_today_at'),
                    1 => $this->translate('labels.opens_tomorrow_at'),
                    default => str_replace('{day}', $i < 7 ? $weekday : $weekday . ', ' . $this->formatDate($day->format('Y-m-d')), $this->translate('labels.opens_on_at')),
                };
                return [
                    'date' => $day->format('Y-m-d'),
                    'time' => $open,
                    'weekday' => $weekday,
                    'is_today' => 0 === $i,
                    'is_tomorrow' => 1 === $i,
                    'label' => trim($prefix . ' ' . $open . ('' !== $suffix ? ' ' . $suffix : '')),
                ];
            }
        }
        return null;
    }

    /**
     * Regel eines Tages: Sonderzeit (Vorrang) oder reguläre Zeit des Wochentags.
     * Einzelne Tage gehen Zeiträumen vor (z. B. ein geöffneter Tag mitten in den Betriebsferien).
     *
     * @return array{0: string, 1: array<int, array<string, string>>, 2?: array<string, mixed>} [status, times, Sonderzeit]
     */
    private function getDayRule(\DateTimeInterface $day): array
    {
        $date = $day->format('Y-m-d');
        $year = (int) $day->format('Y');
        $range = null;
        foreach ($this->data['special'] ?? [] as $special) {
            $start = $this->resolveDate((string) ($special['date'] ?? ''), $year);
            $end = $this->resolveEndDate($special, $start);
            if (null !== $end && $end !== $start) {
                $inRange = $start <= $date && $date <= $end;
                if (!$inRange && $this->isYearly($special)) {
                    // über Silvester: Zeitraum, der im Vorjahr begonnen hat
                    $previousStart = $this->resolveDate((string) $special['date'], $year - 1);
                    $previousEnd = $this->resolveEndDate($special, $previousStart);
                    $inRange = null !== $previousEnd && $previousStart <= $date && $date <= $previousEnd;
                }
                if (null === $range && $inRange) {
                    $range = $special;
                }
                continue;
            }
            if ($start === $date) {
                return [(string) ($special['status'] ?? 'closed'), (array) ($special['times'] ?? []), $special];
            }
        }
        if (null !== $range) {
            return [(string) ($range['status'] ?? 'closed'), (array) ($range['times'] ?? []), $range];
        }
        $regular = $this->data['regular'][strtolower($day->format('l'))] ?? ['status' => 'closed'];
        return [(string) ($regular['status'] ?? 'closed'), (array) ($regular['times'] ?? [])];
    }

    /**
     * Schließzeit eines Zeitfensters; „bis Mitternacht“ (00:00 oder früher als die Öffnung) zählt als 24:00.
     *
     * @param array<string, string> $slot
     */
    private function closeTime(array $slot): string
    {
        $open = $slot['open'] ?? '';
        $close = $slot['close'] ?? '';
        if ('' === $close) {
            return '';
        }
        return $close <= $open ? '24:00' : $close;
    }
    
    /**
     * Enddatum eines Zeitraums: einmalig (YYYY-MM-DD, Ende ab Start) oder jährlich (MM-DD, darf über Silvester gehen).
     * @param array<string, mixed> $entry
     */
    private function resolveEndDate(array $entry, ?string $start): ?string
    {
        $end = (string) ($entry['date_end'] ?? '');
        if (null !== $start && $this->isYearly($entry) && preg_match('/^\d{2}-\d{2}$/', $end)) {
            $year = (int) substr($start, 0, 4);
            return ($year . '-' . $end >= $start ? $year : $year + 1) . '-' . $end;
        }
        if (null === $start || '' === $end || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($entry['date'] ?? ''))) {
            return null;
        }
        return $end >= $start ? $end : null;
    }

    /**
     * Jedes Jahr am selben Datum (MM-DD)?
     * @param array<string, mixed> $entry
     */
    private function isYearly(array $entry): bool
    {
        return 1 === preg_match('/^\d{2}-\d{2}$/', (string) ($entry['date'] ?? ''));
    }

    /**
     * Zeitraum formatieren: „01.12. – 20.12.“, über den Jahreswechsel mit Jahr („28.12.2026 – 06.01.2027“)
     */
    private function formatDateRange(string $start, string $end): string
    {
        if (substr($start, 0, 4) !== substr($end, 0, 4)) {
            return $this->formatDateLong($start) . ' – ' . $this->formatDateLong($end);
        }
        return $this->formatDate($start) . ' – ' . $this->formatDate($end);
    }

    private function formatDateLong(string $date): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) ? $m[3] . '.' . $m[2] . '.' . $m[1] : $date;
    }
    
    /**
     * Rohdaten abrufen
     * @return array<string, mixed>
     */
    public function getRawData(): array
    {
        return $this->data;
    }
    
    // ==================== Private Helper Methods ====================
    
    /**
     * Aktuellen Wochentag-Key ermitteln
     */
    private function getTodayKey(): string
    {
        return strtolower($this->getNow()->format('l'));
    }
    
    /** Uhrzeit mit Zusatz („14:00 Uhr“ bzw. „14:00“) */
    private function withSuffix(string $time): string
    {
        $suffix = $this->translate('labels.time_suffix');
        return '' !== $suffix ? $time . ' ' . $suffix : $time;
    }

    /**
     * Status-Label abrufen
     */
    private function getStatusLabel(string $status): string
    {
        return match ($status) {
            'closed' => $this->translate('status.closed'),
            '24h' => $this->translate('status.open_24h'),
            'open' => $this->translate('status.open'),
            default => $status,
        };
    }
    
    /**
     * Zeitslots formatieren
     * 
     * @return string Formatierte Zeiten (z.B. "09:00–12:00, 14:00–18:00 Uhr")
     * @param array<int, array<string, string>> $times
     */
    private function formatTimeSlots(array $times): string
    {
        if (empty($times)) {
            return '';
        }
        
        $formatted = [];
        foreach ($times as $slot) {
            $formatted[] = ($slot['open'] ?? '') . '–' . ($slot['close'] ?? '');
        }
        
        $result = implode(', ', $formatted);
        $suffix = $this->translate('labels.time_suffix');
        
        return $suffix ? $result . ' ' . $suffix : $result;
    }
    
    /**
     * Tagesstatus formatieren
     * @param array<int, array<string, string>> $times
     */
    private function formatDayStatus(string $status, array $times): string
    {
        return match ($status) {
            'closed' => $this->translate('status.closed'),
            '24h' => $this->translate('status.open_24h'),
            'open' => $this->formatTimeSlots($times),
            default => $status,
        };
    }
    
    /**
     * Datum formatieren
     */
    private function formatDate(?string $date): string
    {
        if (empty($date)) {
            return '';
        }
        
        // Festes Datum (MM-DD)
        if (preg_match('/^(\d{2})-(\d{2})$/', $date, $m)) {
            return $m[2] . '.' . $m[1] . '.';
        }
        
        // ISO-Datum (YYYY-MM-DD)
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return $m[3] . '.' . $m[2] . '.';
        }
        
        return $date;
    }
    
    /**
     * Bewegliches Datum auflösen (easter+X etc.)
     */
    private function resolveDate(string $date, ?int $year = null): ?string
    {
        $year ??= (int) $this->getNow()->format('Y');
        if (empty($date)) {
            return null;
        }
        
        // Bereits ein vollständiges Datum
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $date;
        }
        
        // Festes Datum (MM-DD) für aktuelles Jahr
        if (preg_match('/^(\d{2})-(\d{2})$/', $date, $m)) {
            return $year . '-' . $m[1] . '-' . $m[2];
        }
        
        // Easter-basiertes Datum
        if (str_starts_with($date, 'easter')) {
            
            // Offset extrahieren (easter, easter+0, easter+1, easter-2 etc.)
            $offset = 0;
            if (preg_match('/easter([+-]\d+)/', $date, $m)) {
                $offset = (int) $m[1];
            }
            
            // easter_date() verwenden wenn verfügbar
            if (function_exists('easter_date')) {
                try {
                    $easter = easter_date($year);
                    return date('Y-m-d', $easter + ($offset * 86400));
                } catch (\Throwable $e) {
                    // Fallback bei Fehler
                }
            }
            
            // Fallback: easter_days() verwenden (benötigt auch calendar extension)
            if (function_exists('easter_days')) {
                $days = easter_days($year);
                $easterTimestamp = mktime(0, 0, 0, 3, 21 + $days + $offset, $year);
                return date('Y-m-d', $easterTimestamp);
            }
            
            // Letzter Fallback: Manuelle Berechnung (Anonymous Gregorian algorithm)
            $timestamp = strtotime($this->calculateEaster($year) . ' +' . $offset . ' days');
            return date('Y-m-d', (int) $timestamp);
        }
        
        return null;
    }
    
    /**
     * Manuelle Osterberechnung (Gregorianischer Kalender)
     * Fallback wenn keine PHP calendar extension verfügbar ist
     */
    private function calculateEaster(int $year): string
    {
        // Anonymous Gregorian algorithm
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
    
    /**
     * Prüft ob aktuelle Zeit in einem der Zeitslots liegt
     * @param array<int, array<string, string>> $slots
     */
    private function isTimeInSlots(string $currentTime, array $slots): bool
    {
        foreach ($slots as $slot) {
            $open = $slot['open'] ?? '';
            $close = $this->closeTime($slot);
            
            if ('' !== $open && $currentTime >= $open && $currentTime < $close) {
                return true;
            }
        }
        
        return false;
    }
}
