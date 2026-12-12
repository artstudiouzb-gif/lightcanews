<?php
/**
 * Карточка записи каталога — одна на список раздела и блок «Записи каталога».
 * Что у раздела за поля, решает `CatalogCards::layout()`; карточка только
 * печатает. Подключается `require` в общую область видимости, поэтому свои
 * переменные носят приставку `card` — у блока рядом лежит `$data`.
 *
 * @var array<string, mixed> $type
 * @var array<string, mixed> $entry запись: data уже разобрана, есть is_archived
 * @var array<string, mixed> $cardLayout CatalogCards::layout()
 * @var int $cardIndex номер в списке: первая обложка не ленивая
 * @var string $cardHeading h2 в списке раздела, h3 внутри секции блока
 */

use App\Core\ContentFields;
use App\Core\EventDates;
use App\Core\Locale;
use App\Core\Research;
use App\Models\ContentType;

$cardE = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
$cardLang = Locale::current();
$cardData = is_array($entry['data'] ?? null) ? $entry['data'] : [];
$cardUrl = Locale::url(ContentType::entryPath($type, (string) $entry['slug']));
$cardPast = !empty($entry['is_archived']);
$cardEvents = !empty($cardLayout['events']);
$cardResearch = !empty($cardLayout['research']);
$cardRange = $cardEvents ? EventDates::range($cardData) : null;
$cardBanner = !empty($cardLayout['banner']) ? trim((string) ($cardData['banner_image'] ?? '')) : '';
if ($cardBanner !== '' && !\App\Core\UrlGuard::isSafeMedia($cardBanner)) {
    $cardBanner = '';
}
$cardTag = in_array($cardHeading ?? 'h2', ['h2', 'h3'], true) ? $cardHeading : 'h2';
$cardAuthors = $cardResearch ? Research::authors($cardData[Research::AUTHORS] ?? '') : [];
$cardKind = $cardResearch ? trim((string) ($cardData[Research::KIND] ?? '')) : '';
$cardPdf = $cardResearch ? trim((string) ($cardData[Research::FILE] ?? '')) : '';
$cardMeta = [];
foreach ($cardLayout['short'] as $cardField) {
    $cardName = (string) $cardField['name'];
    if ($cardResearch && !in_array($cardName, [Research::DATE, Research::JOURNAL], true)) {
        continue; // авторы и тип — своими строками, остальное — на странице статьи
    }
    if ($cardEvents && $cardName === EventDates::END) {
        continue; // входит в срок рядом
    }
    if ($cardEvents && $cardName === EventDates::START) {
        if ($cardRange !== null && $cardRange[1] !== $cardRange[0]) {
            $cardMeta[] = [t('Даты проведения'), $cardE(EventDates::label($cardRange[0], $cardRange[1], $cardLang))];
        }
        continue; // однодневное: дата уже на плитке
    }
    $cardValue = ContentFields::displayValue($cardField, $cardData[$cardName] ?? null);
    if ($cardValue !== '') {
        $cardMeta[] = [t((string) $cardField['label']), $cardValue];
    }
}
$cardExcerpt = '';
foreach ($cardLayout['long'] as $cardField) {
    $cardExcerpt = trim(strip_tags(ContentFields::displayValue($cardField, $cardData[$cardField['name']] ?? null)));
    if ($cardExcerpt !== '') {
        $cardExcerpt = mb_strimwidth($cardExcerpt, 0, 180, '…');
        break;
    }
}
$cardDeadline = $cardLayout['deadline'] !== null;
?>
<article class="pt-catcard<?= $cardPast ? ' pt-catcard--past' : '' ?><?= $cardRange !== null ? ' pt-catcard--event' : '' ?>">
    <?php if ($cardRange !== null): ?>
        <?php [$cardY, $cardM, $cardD] = array_map('intval', explode('-', $cardRange[0])); ?>
        <time class="pt-catcard__date" datetime="<?= $cardE($cardRange[0]) ?>">
            <b><?= $cardD ?></b>
            <span><?= $cardE(\App\Core\DateFormatter::monthGenitive($cardM, $cardLang)) ?></span>
            <span><?= $cardY ?></span>
        </time>
    <?php endif; ?>
    <?php if ($cardBanner !== ''): ?>
        <a class="pt-ph pt-ph--4x3 pt-catcard__media" href="<?= $cardE($cardUrl) ?>" tabindex="-1" aria-hidden="true">
            <?= \App\Core\Media::picture($cardBanner, '', null, null, '', $cardIndex > 0, '(max-width: 720px) 100vw, 200px') ?>
        </a>
    <?php endif; ?>
    <div class="pt-catcard__body">
        <?php if ($cardDeadline || ($cardRange !== null && $cardPast)): ?>
            <span class="pt-catcard__status"><?= $cardE(t($cardDeadline ? ($cardPast ? 'Архив' : 'Приём открыт') : 'Завершено')) ?></span>
        <?php endif; ?>
        <?php if ($cardKind !== ''): ?><span class="pt-catcard__kind"><?= $cardE($cardKind) ?></span><?php endif; ?>
        <<?= $cardTag ?> class="pt-catcard__title"><a class="pt-hl" href="<?= $cardE($cardUrl) ?>"><?= $cardE((string) $entry['title']) ?></a></<?= $cardTag ?>>
        <?php if ($cardAuthors !== []): ?><p class="pt-catcard__authors"><?= $cardE(implode(', ', $cardAuthors)) ?></p><?php endif; ?>
        <?php if ($cardMeta !== []): ?>
            <dl class="pt-catcard__meta">
                <?php foreach ($cardMeta as [$cardLabel, $cardMetaValue]): ?><div><dt><?= $cardE($cardLabel) ?></dt><dd><?= $cardMetaValue ?></dd></div><?php endforeach; ?>
            </dl>
        <?php endif; ?>
        <?php if ($cardExcerpt !== ''): ?><p class="pt-catcard__text"><?= $cardE($cardExcerpt) ?></p><?php endif; ?>
        <?php if ($cardPdf !== '' && \App\Core\UrlGuard::isSafeLink($cardPdf)): ?><span class="pt-catcard__pdf">PDF</span><?php endif; ?>
    </div>
</article>
