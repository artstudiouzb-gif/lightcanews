<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\ContentEntry;

/**
 * Карточки записей каталога: что у раздела за поля и какие записи показать.
 *
 * Мест вывода два — список раздела (`portal/catalog.php`) и блок «Записи
 * каталога» (`catalog_feed`), — а разметка карточки одна
 * (`portal/_catcard.php`). Знание «это мероприятия, у них срок» и «запись
 * ушла в архив» лежит здесь один раз: вторая копия в блоке разъехалась бы с
 * разделом при первой правке, и одно и то же мероприятие было бы прошедшим в
 * списке и предстоящим на главной.
 *
 * @phpstan-type CardLayout array{
 *     events: bool,
 *     research: bool,
 *     deadline: string|null,
 *     banner: bool,
 *     kinds: bool,
 *     short: list<array<string, mixed>>,
 *     long: list<array<string, mixed>>
 * }
 */
final class CatalogCards
{
    /** Порядок записей блока. «auto»: у мероприятий — предстоящие, у остальных — новые. */
    public const ORDERS = ['auto', 'latest', 'upcoming'];

    /** Сколько мероприятий просматривается, чтобы найти предстоящие: их немного, календарь берёт столько же. */
    private const UPCOMING_SCAN = 500;

    /**
     * Что у раздела за поля: мероприятия (срок), исследования, тип с
     * дедлайном (вакансии), обложка, фильтр «Тип материала».
     *
     * @param array<string, mixed> $type
     * @param list<array<string, mixed>>|array<int, array<string, mixed>> $fields
     * @return CardLayout
     */
    public static function layout(array $type, array $fields): array
    {
        $fields = array_values($fields);
        $has = static function (string $name, string $fieldType) use ($fields): bool {
            foreach ($fields as $f) {
                if (($f['name'] ?? '') === $name && ($f['field_type'] ?? '') === $fieldType) {
                    return true;
                }
            }

            return false;
        };
        $deadline = null;
        foreach ($fields as $f) {
            if (($f['field_type'] ?? '') === 'date' && in_array($f['name'] ?? '', ['deadline', 'end_date'], true)) {
                $deadline = (string) $f['name'];
                break;
            }
        }

        return [
            'events' => $has(EventDates::START, 'date'),
            'research' => Research::is($type),
            'deadline' => $deadline,
            'banner' => $has('banner_image', 'image'),
            'kinds' => $has('category', 'text'),
            'short' => array_values(array_filter($fields, static fn (array $f): bool => in_array($f['field_type'] ?? '', ['text', 'number', 'date'], true))),
            'long' => array_values(array_filter($fields, static fn (array $f): bool => ($f['field_type'] ?? '') === 'textarea')),
        ];
    }

    /**
     * Запись прошла: мероприятие — после последнего дня срока, вакансия —
     * после дедлайна. $today — «Y-m-d» по времени сайта.
     *
     * @param array<string, mixed> $data
     * @param CardLayout $layout
     */
    public static function isArchived(array $data, array $layout, string $today): bool
    {
        if ($layout['deadline'] !== null) {
            $deadline = trim((string) ($data[$layout['deadline']] ?? ''));
            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $deadline) === 1) {
                return substr($deadline, 0, 10) < $today;
            }
        }

        return $layout['events'] && EventDates::isPast($data, $today);
    }

    /** Порядок, которым блок выбирает записи на деле: предстоящие бывают только у мероприятий. */
    public static function resolveOrder(string $order, bool $events): string
    {
        if (!in_array($order, self::ORDERS, true) || $order === 'auto') {
            return $events ? 'upcoming' : 'latest';
        }

        return $order === 'upcoming' && !$events ? 'latest' : $order;
    }

    /**
     * Записи для блока: опубликованные на языке страницы, с разобранными
     * данными и отметкой архива. Предстоящие — ещё не закончившиеся,
     * ближайшие первыми (идущее сейчас стоит раньше будущего).
     *
     * @param array<string, mixed> $type
     * @param CardLayout $layout
     * @return list<array<string, mixed>>
     */
    public static function feed(array $type, array $layout, string $order, int $limit, string $kind, string $lang, string $today): array
    {
        $limit = max(1, min(12, $limit));
        $match = $layout['kinds'] && trim($kind) !== '' ? ['category' => trim($kind)] : [];
        $upcoming = self::resolveOrder($order, $layout['events']) === 'upcoming';
        $rows = ContentEntry::forTypePublic((int) $type['id'], '', 'new', $upcoming ? self::UPCOMING_SCAN : $limit, 0, $lang, $match);

        $entries = [];
        foreach ($rows as $row) {
            $data = json_decode((string) ($row['data'] ?? ''), true);
            $row['data'] = is_array($data) ? $data : [];
            $row['is_archived'] = self::isArchived($row['data'], $layout, $today);
            if ($upcoming) {
                $range = EventDates::range($row['data']);
                if ($range === null || $range[1] < $today) {
                    continue;
                }
                $row['_start'] = $range[0];
            }
            $entries[] = $row;
        }
        if ($upcoming) {
            usort($entries, static fn (array $a, array $b): int => [$a['_start'], (int) $a['id']] <=> [$b['_start'], (int) $b['id']]);
        }

        return array_slice($entries, 0, $limit);
    }
}
