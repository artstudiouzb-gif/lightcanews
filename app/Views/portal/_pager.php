<?php
/**
 * Полоса страниц портала: общая для ленты новостей и каталогов.
 *
 * @var int $page
 * @var int $pages
 * @var callable(int): string $pageUrl
 */

use App\Core\Pager;

if ($pages < 2) {
    return;
}
?>
<nav class="pt-pager" aria-label="<?= htmlspecialchars(t('Страницы'), ENT_QUOTES) ?>">
    <?php if ($page > 1): ?><a rel="prev" href="<?= htmlspecialchars($pageUrl($page - 1), ENT_QUOTES) ?>" aria-label="<?= htmlspecialchars(t('Предыдущая страница'), ENT_QUOTES) ?>">←</a><?php endif; ?>
    <?php foreach (Pager::items($page, $pages) as $pagerItem): ?>
        <?php if ($pagerItem === null): ?><span class="pt-pager__gap" aria-hidden="true">…</span>
        <?php elseif ($pagerItem === $page): ?><span aria-current="page"><?= (int) $pagerItem ?></span>
        <?php else: ?><a href="<?= htmlspecialchars($pageUrl($pagerItem), ENT_QUOTES) ?>"><?= (int) $pagerItem ?></a><?php endif; ?>
    <?php endforeach; ?>
    <?php if ($page < $pages): ?><a rel="next" href="<?= htmlspecialchars($pageUrl($page + 1), ENT_QUOTES) ?>" aria-label="<?= htmlspecialchars(t('Следующая страница'), ENT_QUOTES) ?>">→</a><?php endif; ?>
</nav>
