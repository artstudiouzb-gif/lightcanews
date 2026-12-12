<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Срок мероприятия: «Дата проведения» (`event_date`) и необязательная «Дата
 * окончания» (`event_end_date`) у записи каталога «Мероприятия».
 *
 * Правило одно на календарь, список, страницу записи и микроразметку:
 * пустая, неразборчивая или более ранняя, чем начало, дата окончания
 * означает однодневное мероприятие. Проверять это при сохранении мало —
 * данные приезжают и из записей, сохранённых до появления поля.
 */
final class EventDates
{
    public const START = 'event_date';
    public const END = 'event_end_date';

    /** Предел срока: календарь раскладывает событие по дням, год — с запасом. */
    public const MAX_DAYS = 366;

    /**
     * @param array<string, mixed> $data данные записи
     * @param string|null $endKey null — у записи только дата начала
     * @return array{0: string, 1: string}|null [начало, конец] в «Y-m-d»
     */
    public static function range(array $data, string $startKey = self::START, ?string $endKey = self::END): ?array
    {
        $start = self::valid($data[$startKey] ?? null);
        if ($start === null) {
            return null;
        }
        $end = $endKey === null ? null : self::valid($data[$endKey] ?? null);
        if ($end === null || $end < $start) {
            return [$start, $start];
        }
        $limit = (new \DateTimeImmutable($start))->modify('+' . (self::MAX_DAYS - 1) . ' days')->format('Y-m-d');

        return [$start, min($end, $limit)];
    }

    /**
     * Мероприятие прошло: последний его день раньше $today («Y-m-d»).
     *
     * @param array<string, mixed> $data
     */
    public static function isPast(array $data, string $today): bool
    {
        $range = self::range($data);

        return $range !== null && $range[1] < $today;
    }

    /**
     * Дни срока внутри месяца — для клеток календаря.
     *
     * @return list<string>
     */
    public static function daysInMonth(string $start, string $end, int $year, int $month): array
    {
        $first = sprintf('%04d-%02d-01', $year, $month);
        $last = (new \DateTimeImmutable($first))->format('Y-m-t');
        $from = max($start, $first);
        $to = min($end, $last);
        $days = [];
        for ($d = new \DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
            $days[] = $d->format('Y-m-d');
        }

        return $days;
    }

    /**
     * Срок словами: «12–14 сентября 2026 г.», «30 сентября – 2 октября
     * 2026 г.», «28 декабря 2026 г. – 3 января 2027 г.». Один день —
     * `DateFormatter::long`.
     */
    public static function label(string $start, string $end, string $lang = 'ru'): string
    {
        if ($end === $start) {
            return DateFormatter::long($start, $lang);
        }
        [$y1, $m1, $d1] = array_map('intval', explode('-', $start));
        [$y2, $m2, $d2] = array_map('intval', explode('-', $end));
        $mon1 = DateFormatter::monthGenitive($m1, $lang);
        $mon2 = DateFormatter::monthGenitive($m2, $lang);

        if ($y1 !== $y2) {
            return DateFormatter::long($start, $lang) . ' – ' . DateFormatter::long($end, $lang);
        }

        return match ($lang) {
            'uz' => $m1 === $m2
                ? sprintf('%d–%d-%s, %d-yil', $d1, $d2, $mon1, $y1)
                : sprintf('%d-%s – %d-%s, %d-yil', $d1, $mon1, $d2, $mon2, $y1),
            'en' => $m1 === $m2
                ? sprintf('%s %d–%d, %d', $mon1, $d1, $d2, $y1)
                : sprintf('%s %d – %s %d, %d', $mon1, $d1, $mon2, $d2, $y1),
            default => $m1 === $m2
                ? sprintf('%d–%d %s %d г.', $d1, $d2, $mon1, $y1)
                : sprintf('%d %s – %d %s %d г.', $d1, $mon1, $d2, $mon2, $y1),
        };
    }

    private static function valid(mixed $value): ?string
    {
        $value = trim(is_scalar($value) ? (string) $value : '');
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $value;
    }
}
