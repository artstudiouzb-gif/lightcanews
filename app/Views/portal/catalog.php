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
 * @var list<string> $kinds значения «Типа материала» для фильтра
 * @var string $kind выбранный тип или ''
 */

use App\Core\Locale;
use App\Core\Pager;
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
$cardLayout = \App\Core\CatalogCards::layout($type, $fields);
$isEvents = $cardLayout['events'];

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
            <li>
                <?php $cardIndex = $i; $cardHeading = 'h2'; require __DIR__ . '/_catcard.php'; ?>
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
