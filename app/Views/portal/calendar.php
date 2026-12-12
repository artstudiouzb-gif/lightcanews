<?php
/**
 * Календарь мероприятий в шаблоне портала: месячная сетка (многодневное
 * мероприятие стоит в каждом своём дне) и список месяца, где оно одно, со
 * сроком. На узком экране сетка не ужимается до нечитаемого, а прячется:
 * список месяца говорит то же самое.
 *
 * @var array<string, mixed> $type
 * @var list<list<array{day: int|null, date: string|null}>> $weeks
 * @var array<string, list<array<string, mixed>>> $byDate
 * @var string $calLabel
 * @var string $prevMonth
 * @var string $nextMonth
 * @var string $today
 * @var list<string> $weekdays
 */

use App\Core\DateFormatter;
use App\Core\EventDates;
use App\Core\Locale;
use App\Models\ContentType;

$e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
$lang = Locale::current();
$metaTitle = t('Календарь мероприятий');
$metaDescription = t((string) ($type['description'] ?? ''));
$listUrl = Locale::url(ContentType::path($type));
$crumbs = [
    ['label' => t('Главная'), 'url' => Locale::url('/')],
    ['label' => t('Мероприятия'), 'url' => $listUrl],
    ['label' => t('Календарь')],
];
$calUrl = Locale::url('calendar');
$entryUrl = static fn (array $ev): string => Locale::url(ContentType::entryPath($type, (string) $ev['slug']));

// Список месяца: каждое мероприятие один раз, в порядке первого дня.
$monthEvents = [];
foreach ($byDate as $events) {
    foreach ($events as $ev) {
        $key = (string) ($ev['id'] ?? $ev['slug'] ?? '');
        $monthEvents[$key] ??= $ev;
    }
}

$adPlace = 'catalog';
require __DIR__ . '/_top.php';
?>
<div class="pt-wrap pt-sec pt-cal">
    <?php require __DIR__ . '/_crumbs.php'; ?>
    <header class="pt-sec-head pt-sec-head--page">
        <h1><?= $e(t('Календарь мероприятий')) ?></h1>
        <a class="pt-btn" href="<?= $e($listUrl) ?>"><?= $e(t('Списком')) ?></a>
    </header>

    <nav class="pt-cal__nav" aria-label="<?= $e(t('Календарь')) ?>">
        <a class="pt-btn pt-btn--icon" href="<?= $e($calUrl . '?m=' . $prevMonth) ?>" aria-label="<?= $e(t('Предыдущий месяц')) ?>">←</a>
        <h2 class="pt-cal__label"><?= $e($calLabel) ?></h2>
        <a class="pt-btn pt-btn--icon" href="<?= $e($calUrl . '?m=' . $nextMonth) ?>" aria-label="<?= $e(t('Следующий месяц')) ?>">→</a>
    </nav>

    <table class="pt-cal__grid" aria-label="<?= $e(t('Календарь на') . ' ' . $calLabel) ?>">
        <thead><tr><?php foreach ($weekdays as $wd): ?><th scope="col"><?= $e((string) $wd) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($weeks as $week): ?>
            <tr>
            <?php foreach ($week as $cell): ?>
                <?php if ($cell['day'] === null): ?>
                    <td class="pt-cal__cell pt-cal__cell--empty"></td>
                <?php else: ?>
                    <?php $events = $byDate[$cell['date']] ?? []; ?>
                    <td class="pt-cal__cell<?= $cell['date'] === $today ? ' pt-cal__cell--today' : '' ?>"<?= $cell['date'] === $today ? ' aria-current="date"' : '' ?>>
                        <span class="pt-cal__day"><?= (int) $cell['day'] ?></span>
                        <?php foreach ($events as $ev): ?>
                            <a class="pt-cal__event" href="<?= $e($entryUrl($ev)) ?>" title="<?= $e((string) $ev['title']) ?>"><?= $e(mb_strimwidth((string) $ev['title'], 0, 40, '…')) ?></a>
                        <?php endforeach; ?>
                    </td>
                <?php endif; ?>
            <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php $adKey = 'mid'; require __DIR__ . '/_ad.php'; ?>

    <section class="pt-cal__month">
        <h2 class="pt-art__docs-title"><?= $e(t('Мероприятия месяца')) ?></h2>
        <?php if ($monthEvents === []): ?>
            <p class="pt-empty"><?= $e(t('В этом месяце мероприятий нет.')) ?></p>
        <?php else: ?>
            <ul class="pt-cat__list">
            <?php foreach ($monthEvents as $ev): ?>
                <?php
                $data = is_array($ev['data'] ?? null) ? $ev['data'] : [];
                [$start, $end] = EventDates::range($data) ?? ['', ''];
                $when = $start === '' ? '' : ($end !== $start ? EventDates::label($start, $end, $lang) : DateFormatter::long($start, $lang));
                $time = trim((string) ($data['event_time'] ?? ''));
                $place = trim((string) ($data['location'] ?? ''));
                ?>
                <li>
                    <article class="pt-catcard pt-catcard--event">
                        <?php if ($start !== ''): ?>
                            <?php [$ry, $rm, $rd] = array_map('intval', explode('-', $start)); ?>
                            <time class="pt-catcard__date" datetime="<?= $e($start) ?>"><b><?= $rd ?></b><span><?= $e(DateFormatter::monthGenitive($rm, $lang)) ?></span><span><?= $ry ?></span></time>
                        <?php endif; ?>
                        <div class="pt-catcard__body">
                            <h3 class="pt-catcard__title"><a class="pt-hl" href="<?= $e($entryUrl($ev)) ?>"><?= $e((string) $ev['title']) ?></a></h3>
                            <dl class="pt-catcard__meta">
                                <?php if ($when !== ''): ?><div><dt><?= $e(t('Даты проведения')) ?></dt><dd><?= $e($when . ($time !== '' ? ', ' . $time : '')) ?></dd></div><?php endif; ?>
                                <?php if ($place !== ''): ?><div><dt><?= $e(t('Место проведения')) ?></dt><dd><?= $e($place) ?></dd></div><?php endif; ?>
                            </dl>
                        </div>
                    </article>
                </li>
            <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
