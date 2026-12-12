<?php
/**
 * Запись каталога в шаблоне портала. Длинные поля (описание, картинки) — в
 * основной колонке, короткие и файлы — в карточке справа. У мероприятия
 * карточка называется «О мероприятии» и показывает срок одной строкой;
 * поисковикам уходит Event с датами начала и окончания.
 *
 * @var array<string, mixed> $type
 * @var list<array<string, mixed>> $fields
 * @var array<string, mixed> $entry
 */

use App\Core\ContentFields;
use App\Core\EventDates;
use App\Core\Locale;
use App\Core\UrlGuard;
use App\Models\ContentType;

$e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
$lang = Locale::current();
$data = is_array($entry['data'] ?? null) ? $entry['data'] : [];
$typeName = t((string) $type['name']);
$typeUrl = Locale::url(ContentType::path($type));
$isEvent = (string) ($type['slug'] ?? '') === 'meropriyatiya';
$eventRange = $isEvent ? EventDates::range($data) : null;
$banner = trim((string) ($data['banner_image'] ?? ''));
if ($banner !== '' && !UrlGuard::isSafeMedia($banner)) {
    $banner = '';
}

$metaTitle = (string) $entry['title'];
$metaDescription = '';
foreach ($fields as $f) {
    if (in_array($f['field_type'], ['textarea', 'text'], true)) {
        $raw = trim(strip_tags((string) ($data[$f['name']] ?? '')));
        if ($raw !== '') {
            $metaDescription = mb_substr($raw, 0, 200);
            break;
        }
    }
}
if ($banner !== '') {
    $ogImage = $banner;
}
$crumbs = [
    ['label' => t('Главная'), 'url' => Locale::url('/')],
    ['label' => $typeName, 'url' => $typeUrl],
    ['label' => (string) $entry['title']],
];

$mainTypes = ['textarea', 'image'];
$mainFields = array_values(array_filter($fields, static fn (array $f): bool => in_array($f['field_type'], $mainTypes, true) && $f['name'] !== 'banner_image'));
$sideFields = array_values(array_filter($fields, static fn (array $f): bool => !in_array($f['field_type'], $mainTypes, true) && $f['name'] !== 'banner_image'));

$facts = [];
$files = [];
foreach ($sideFields as $f) {
    $name = (string) $f['name'];
    if ($f['field_type'] === 'file') {
        $file = trim((string) ($data[$name] ?? ''));
        if ($file !== '' && UrlGuard::isSafeLink($file)) {
            $files[] = [t((string) $f['label']), $file];
        }
        continue;
    }
    if ($isEvent && $name === EventDates::END) {
        continue; // входит в срок у даты начала
    }
    $label = t((string) $f['label']);
    $val = ContentFields::displayValue($f, $data[$name] ?? null);
    if ($isEvent && $name === EventDates::START && $eventRange !== null && $eventRange[1] !== $eventRange[0]) {
        $label = t('Даты проведения');
        $val = $e(EventDates::label($eventRange[0], $eventRange[1], $lang));
    }
    if ($val !== '') {
        $facts[] = [$label, $val];
    }
}

$adPlace = 'catalog';
require __DIR__ . '/_top.php';
?>
<div class="pt-wrap pt-entry">
    <header class="pt-entry__head">
        <?php require __DIR__ . '/_crumbs.php'; ?>
        <a class="pt-art__badge" href="<?= $e($typeUrl) ?>"><?= $e($typeName) ?></a>
        <h1 class="pt-art__title"><?= $e((string) $entry['title']) ?></h1>
        <p class="pt-meta"><?= $e(t('Опубликовано')) ?> <time datetime="<?= $e(\App\Core\DateFormatter::format((string) $entry['created_at'], 'Y-m-d')) ?>"><?= $e(\App\Core\DateFormatter::long((string) $entry['created_at'], $lang)) ?></time></p>
    </header>

    <div class="pt-entry__main">
        <?php if ($banner !== ''): ?>
            <figure class="pt-art__figure">
                <div class="pt-ph pt-ph--16x9"><?= \App\Core\Media::picture($banner, (string) $entry['title'], null, null, '', false, '(max-width: 1080px) 100vw, 760px', true) ?></div>
            </figure>
        <?php endif; ?>
        <?php $hasMain = false; ?>
        <?php foreach ($mainFields as $f): ?>
            <?php $val = ContentFields::displayValue($f, $data[$f['name']] ?? null); ?>
            <?php if ($val === '') { continue; } $hasMain = true; ?>
            <section class="pt-entry__section">
                <h2 class="pt-art__docs-title"><?= $e(t((string) $f['label'])) ?></h2>
                <div class="rich-content"><?= $val ?></div>
            </section>
        <?php endforeach; ?>
        <?php if (!$hasMain): ?><p class="pt-empty"><?= $e(t('Описание не заполнено.')) ?></p><?php endif; ?>
        <?php $adKey = 'mid'; require __DIR__ . '/_ad.php'; ?>
        <p><a class="pt-btn" href="<?= $e($typeUrl) ?>">← <?= $e(t('Ко всем записям раздела')) ?></a></p>
    </div>

    <aside class="pt-entry__side">
        <?php $adKey = 'article'; require __DIR__ . '/_ad.php'; ?>
        <?php if ($facts !== [] || $files !== []): ?>
        <div class="pt-side-card pt-entry__facts">
            <div class="pt-side-card__head"><?= $e(t($isEvent ? 'О мероприятии' : 'Сведения')) ?></div>
            <?php if ($facts !== []): ?>
                <dl class="pt-event">
                    <?php foreach ($facts as [$label, $value]): ?><div><dt><?= $e($label) ?></dt><dd><?= $value ?></dd></div><?php endforeach; ?>
                </dl>
            <?php endif; ?>
            <?php foreach ($files as [$label, $file]): ?>
                <a class="pt-btn pt-btn--wide pt-entry__file" href="<?= $e($file) ?>" target="_blank" rel="noopener" download><?= $e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php $adKey = 'partner'; require __DIR__ . '/_ad.php'; ?>
    </aside>
</div>
<?php
if ($isEvent) {
    $schemaBase = \App\Core\AppUrl::base();
    $eventStart = (string) ($eventRange[0] ?? '');
    $eventEnd = $eventRange !== null && $eventRange[1] !== $eventRange[0] ? $eventRange[1] : '';
    $eventTime = trim((string) ($data['event_time'] ?? ''));
    // Время — свободный текст; в startDate идёт только «ЧЧ:ММ».
    if ($eventStart !== '' && preg_match('/^\d{1,2}:\d{2}$/', $eventTime) === 1) {
        $eventStart .= 'T' . str_pad($eventTime, 5, '0', STR_PAD_LEFT);
    }
    $schemaImage = $banner;
    if ($schemaImage !== '' && !preg_match('#^https?://#i', $schemaImage)) {
        $schemaImage = $schemaBase . '/' . ltrim($schemaImage, '/');
    }
    echo \App\Core\SchemaOrg::render(\App\Core\SchemaOrg::event(
        (string) $entry['title'],
        $schemaBase . Locale::url(ContentType::entryPath($type, (string) $entry['slug'])),
        $eventStart,
        (string) ($data['location'] ?? ''),
        strip_tags((string) ($data['summary'] ?? '')),
        $schemaImage,
        $eventEnd
    )), "\n";
}
?>
<?php require __DIR__ . '/_bottom.php'; ?>
