<?php
/**
 * «Записи каталога»: свежие исследования, ближайшие мероприятия и любые
 * другие разделы каталога. Карточка — та же, что в списке раздела
 * (`portal/_catcard.php`), поэтому заголовок записи здесь h3: h2 занят
 * шапкой секции.
 *
 * @var array $data
 * @var int $blockId
 */
$type = is_array($data['_type'] ?? null) ? $data['_type'] : null;
if ($type === null) {
    return; // раздел не выбран или закрыт — причину называет форма блока
}
$entries = is_array($data['_entries'] ?? null) ? $data['_entries'] : [];
$cardLayout = (array) ($data['_layout'] ?? []);
$catfeedGrid = (string) $data['layout'] === 'grid';
$catfeedCols = (int) $data['columns'];
$head = \App\Core\SectionHead::render([
    'title' => (string) ($data['title'] ?? ''),
    'all_text' => (string) ($data['all_text'] ?? ''),
    'all_url' => (string) ($data['all_url'] ?? ''),
]);
$catfeedEmpty = ($data['_order'] ?? '') === 'upcoming'
    ? t('Ближайших мероприятий пока нет.')
    : t('В этом разделе пока нет опубликованных записей.');
?>
<div class="pt-catfeed pt-catfeed--<?= $catfeedGrid ? 'grid pt-catfeed--cols-' . $catfeedCols : 'list' ?>">
    <?= $head ?>
    <?php if ($entries === []): ?>
        <p class="pt-empty"><?= htmlspecialchars($catfeedEmpty, ENT_QUOTES) ?></p>
    <?php else: ?>
        <ul class="pt-cat__list">
            <?php foreach (array_values($entries) as $cardIndex => $entry): ?>
                <li><?php $cardHeading = 'h3'; require APP_ROOT . '/app/Views/portal/_catcard.php'; ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
