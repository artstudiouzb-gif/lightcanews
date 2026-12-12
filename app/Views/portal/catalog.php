<?php
/**
 * Раздел каталога в шаблоне портала (исследования, мероприятия, вакансии…):
 * поиск, сортировка и фильтр по «Типу материала», карточки записей и полоса
 * страниц. У исследования карточка — тип, заголовок, авторы, аннотация. У мероприятий
 * карточка начинается с даты, а многодневное получает срок словами;
 * прошедшее приглушено. Реклама — место «Мероприятия и каталоги».
 *
 * @var array<string, mixed> $type
 * @var list<array<string, mixed>> $fields
 * @var list<array<string, mixed>> $entries
 * @var string $q
 * @var string $sort
 * @var int $page
 * @var int $pages
 * @var int $total
 * @var bool $hasDeadline
 * @var list<string> $kinds значения «Типа материала» для фильтра
 * @var string $kind выбранный тип или ''
 */

use App\Core\ContentFields;
use App\Core\EventDates;
use App\Core\Locale;
use App\Core\Pager;
use App\Core\Research;
use App\Models\ContentType;

$e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
$lang = Locale::current();
$typeName = t((string) $type['name']);
$typeLead = t((string) ($type['description'] ?? ''));
$metaTitle = $typeName;
$metaDescription = $typeLead;
$baseUrl = Locale::url(ContentType::path($type));
$kinds = $kinds ?? [];
$kind = $kind ?? '';
$isResearch = Research::is($type);
$isEvents = array_filter($fields, static fn (array $f): bool => $f['name'] === EventDates::START && $f['field_type'] === 'date') !== [];

$pageUrl = static function (int $p, ?string $forKind = null) use ($baseUrl, $q, $sort, $kind): string {
    $forKind ??= $kind;
    $params = array_filter([
        'category' => $forKind !== '' ? $forKind : null,
        'q' => $q !== '' ? $q : null,
        'sort' => $sort !== 'new' ? $sort : null,
        'page' => $p > 1 ? $p : null,
    ], static fn ($value): bool => $value !== null);

    return $baseUrl . ($params === [] ? '' : '?' . http_build_query($params));
};
['prev' => $pagerPrev, 'next' => $pagerNext] = Pager::relLinks($page, $pages, $pageUrl);
$crumbs = [['label' => t('Главная'), 'url' => Locale::url('/')], ['label' => $typeName]];

// В строке карточки — короткие поля; срок мероприятия собирается из двух дат.
$shortFields = array_values(array_filter($fields, static fn (array $f): bool => in_array($f['field_type'], ['text', 'number', 'date'], true)));
$longFields = array_values(array_filter($fields, static fn (array $f): bool => $f['field_type'] === 'textarea'));
$hasBanner = array_filter($fields, static fn (array $f): bool => $f['name'] === 'banner_image' && $f['field_type'] === 'image') !== [];

$adPlace = 'catalog';
require __DIR__ . '/_top.php';
?>
<div class="pt-wrap pt-sec pt-cat">
    <?php require __DIR__ . '/_crumbs.php'; ?>
    <header class="pt-sec-head pt-sec-head--page">
        <h1><?= $e($typeName) ?></h1>
        <?php if ($isEvents && (string) ($type['slug'] ?? '') === 'meropriyatiya'): ?>
            <a class="pt-btn" href="<?= $e(Locale::url('calendar')) ?>"><?= $e(t('Календарь')) ?></a>
        <?php endif; ?>
    </header>
    <?php if ($typeLead !== ''): ?><p class="pt-cat__lead"><?= $e($typeLead) ?></p><?php endif; ?>

    <form class="pt-cat__tools" method="get" action="<?= $e($baseUrl) ?>" role="search">
        <input type="search" name="q" value="<?= $e($q) ?>" placeholder="<?= $e(t('Поиск в разделе')) ?>" aria-label="<?= $e(t('Поиск в разделе')) ?>">
        <select name="sort" aria-label="<?= $e(t('Сортировка')) ?>">
            <option value="new"<?= $sort === 'new' ? ' selected' : '' ?>><?= $e(t('Сначала новые')) ?></option>
            <option value="old"<?= $sort === 'old' ? ' selected' : '' ?>><?= $e(t('Сначала старые')) ?></option>
            <option value="title"<?= $sort === 'title' ? ' selected' : '' ?>><?= $e(t('По алфавиту')) ?></option>
        </select>
        <button class="pt-btn pt-btn--brand" type="submit"><?= $e(t('Найти')) ?></button>
        <?php if ($kind !== ''): ?><input type="hidden" name="category" value="<?= $e($kind) ?>"><?php endif; ?>
        <?php if ($q !== '' || $kind !== ''): ?><a class="pt-btn pt-cat__reset" href="<?= $e($baseUrl) ?>"><?= $e(t('Сбросить')) ?></a><?php endif; ?>
    </form>

    <?php if (count($kinds) > 1): ?>
        <nav class="pt-filters pt-filters--links pt-cat__kinds" aria-label="<?= $e(t('Тип материала')) ?>">
            <a<?= $kind === '' ? ' aria-current="page"' : '' ?> href="<?= $e($pageUrl(1, '')) ?>"><?= $e(t('Все')) ?></a>
            <?php foreach ($kinds as $k): ?>
                <a<?= $kind === $k ? ' aria-current="page"' : '' ?> href="<?= $e($pageUrl(1, $k)) ?>"><?= $e($k) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if ($entries === []): ?>
        <p class="pt-empty"><?= $e($q !== '' || $kind !== '' ? t('По вашему запросу ничего не найдено.') : t('В этом разделе пока нет опубликованных записей.')) ?></p>
    <?php else: ?>
        <p class="pt-cat__count"><?= $e(t('Найдено:')) ?> <b><?= (int) $total ?></b></p>
        <ul class="pt-cat__list">
        <?php foreach ($entries as $i => $entry): ?>
            <?php
            $data = is_array($entry['data'] ?? null) ? $entry['data'] : [];
            $url = Locale::url(ContentType::entryPath($type, (string) $entry['slug']));
            $past = !empty($entry['is_archived']);
            $range = $isEvents ? EventDates::range($data) : null;
            $banner = $hasBanner ? trim((string) ($data['banner_image'] ?? '')) : '';
            if ($banner !== '' && !\App\Core\UrlGuard::isSafeMedia($banner)) {
                $banner = '';
            }
            $meta = [];
            $authors = $isResearch ? Research::authors($data[Research::AUTHORS] ?? '') : [];
            $entryKind = $isResearch ? trim((string) ($data[Research::KIND] ?? '')) : '';
            $pdf = $isResearch ? trim((string) ($data[Research::FILE] ?? '')) : '';
            foreach ($shortFields as $f) {
                $name = (string) $f['name'];
                if ($isResearch && !in_array($name, [Research::DATE, Research::JOURNAL], true)) {
                    continue; // авторы и тип — своими строками, остальное — на странице статьи
                }
                if ($isEvents && $name === EventDates::END) {
                    continue; // входит в срок рядом
                }
                if ($isEvents && $name === EventDates::START) {
                    if ($range !== null && $range[1] !== $range[0]) {
                        $meta[] = [t('Даты проведения'), $e(EventDates::label($range[0], $range[1], $lang))];
                    }
                    continue; // однодневное: дата уже на плитке
                }
                $val = ContentFields::displayValue($f, $data[$name] ?? null);
                if ($val !== '') {
                    $meta[] = [t((string) $f['label']), $val];
                }
            }
            $excerpt = '';
            foreach ($longFields as $f) {
                $excerpt = trim(strip_tags(ContentFields::displayValue($f, $data[$f['name']] ?? null)));
                if ($excerpt !== '') {
                    $excerpt = mb_strimwidth($excerpt, 0, 180, '…');
                    break;
                }
            }
            ?>
            <li>
                <article class="pt-catcard<?= $past ? ' pt-catcard--past' : '' ?><?= $range !== null ? ' pt-catcard--event' : '' ?>">
                    <?php if ($range !== null): ?>
                        <?php [$ry, $rm, $rd] = array_map('intval', explode('-', $range[0])); ?>
                        <time class="pt-catcard__date" datetime="<?= $e($range[0]) ?>">
                            <b><?= $rd ?></b>
                            <span><?= $e(\App\Core\DateFormatter::monthGenitive($rm, $lang)) ?></span>
                            <span><?= $ry ?></span>
                        </time>
                    <?php endif; ?>
                    <?php if ($banner !== ''): ?>
                        <a class="pt-ph pt-ph--4x3 pt-catcard__media" href="<?= $e($url) ?>" tabindex="-1" aria-hidden="true">
                            <?= \App\Core\Media::picture($banner, '', null, null, '', $i > 0, '(max-width: 720px) 100vw, 200px') ?>
                        </a>
                    <?php endif; ?>
                    <div class="pt-catcard__body">
                        <?php if ($hasDeadline || ($range !== null && $past)): ?>
                            <span class="pt-catcard__status"><?= $e(t($hasDeadline ? ($past ? 'Архив' : 'Приём открыт') : 'Завершено')) ?></span>
                        <?php endif; ?>
                        <?php if ($entryKind !== ''): ?><span class="pt-catcard__kind"><?= $e($entryKind) ?></span><?php endif; ?>
                        <h2 class="pt-catcard__title"><a class="pt-hl" href="<?= $e($url) ?>"><?= $e((string) $entry['title']) ?></a></h2>
                        <?php if ($authors !== []): ?><p class="pt-catcard__authors"><?= $e(implode(', ', $authors)) ?></p><?php endif; ?>
                        <?php if ($meta !== []): ?>
                            <dl class="pt-catcard__meta">
                                <?php foreach ($meta as [$label, $value]): ?><div><dt><?= $e($label) ?></dt><dd><?= $value ?></dd></div><?php endforeach; ?>
                            </dl>
                        <?php endif; ?>
                        <?php if ($excerpt !== ''): ?><p class="pt-catcard__text"><?= $e($excerpt) ?></p><?php endif; ?>
                        <?php if ($pdf !== '' && \App\Core\UrlGuard::isSafeLink($pdf)): ?><span class="pt-catcard__pdf">PDF</span><?php endif; ?>
                    </div>
                </article>
            </li>
            <?php
            // Баннер — после третьей записи; пустая зона не оставляет пункта списка.
            if ($i === 2 && count($entries) > 3) {
                $adKey = 'mid';
                ob_start();
                require __DIR__ . '/_ad.php';
                $adHtml = trim((string) ob_get_clean());
                if ($adHtml !== '') {
                    echo '<li class="pt-cat__ad">', $adHtml, '</li>';
                }
            }
            ?>
        <?php endforeach; ?>
        </ul>
        <?php require __DIR__ . '/_pager.php'; ?>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
