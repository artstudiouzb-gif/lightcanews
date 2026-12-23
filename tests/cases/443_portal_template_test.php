<?php

declare(strict_types=1);

use App\Core\Portal\Portal;
use App\Models\Setting;

/*
 * Новый шаблон портала — отдельный слой, а не перекраска темы госсайта:
 * свои вьюхи, свой CSS и скрипт. Проверяется вывод: главная печатает шапку и
 * подвал портала и не тянет за собой бандл прежней темы.
 */

function portal_home_html(array $home): string
{
    $_SERVER['REQUEST_URI'] = '/';

    return render_view('app/Views/portal/home.php', [
        'home' => $home,
        'metaTitle' => '',
        'metaDescription' => '',
    ]);
}

test('Портал: шаблон включён по умолчанию, прежний — запасной выход', function (): void {
    Setting::set('public_template', '');
    assert_true(Portal::enabled());
    Setting::set('public_template', 'classic');
    assert_true(!Portal::enabled());
    Setting::set('public_template', 'portal');
    assert_true(Portal::enabled());
});

test('Портал: главная собрана своим шаблоном, без бандла прежней темы', function (): void {
    $cards = Portal::cards(sample_news_rows(5), 'ru');
    $html = portal_home_html([
        'lead' => $cards[0], 'grid' => array_slice($cards, 1, 3), 'also' => [],
        'feed' => $cards, 'picks' => [], 'regions' => [], 'voices' => [],
    ]);

    assert_contains('class="pt-mast"', $html);
    assert_contains('class="pt-foot"', $html);
    assert_contains('/assets/portal/portal.css', $html);
    assert_contains('/assets/portal/portal.js', $html);
    assert_not_contains('public.min.css', $html, 'бандл прежней темы на портале не подключается');
    assert_contains('Новость 0', $html);
    assert_contains('href="/news/probe-news-1"', $html);
    // Пустые секции не печатаются рамкой с заголовком.
    assert_not_contains('pt-picks', $html);
    assert_not_contains('data-pt-regions', $html);
});

test('Портал: акцент и основной цвет приходят из «Дизайна»', function (): void {
    Setting::set('color_accent', '#123456');
    Setting::set('color_primary', '#654321');
    $html = portal_home_html(['lead' => null, 'feed' => []]);
    assert_contains('--brand:#123456;--brand-deep:#654321', $html);
    assert_contains('Пока нет опубликованных новостей.', $html);
});

test('Портал: ширина сайта и колонки ленты — из «Дизайна»', function (): void {
    ensure_test_db();
    reset_design_state();
    Setting::set('design_container_custom', '1300px');
    Setting::set('design_portal_feed_width', '340');
    $html = portal_home_html(['lead' => null, 'feed' => []]);
    assert_contains('--wrap:1300px', $html, 'ширина контейнера доходит до портала');
    assert_contains('--pt-feed-w:340px', $html, 'ширина ленты новостей');
    Setting::set('design_portal_feed_width', '9000');
    Setting::set('design_container_custom', '');
    $html = portal_home_html(['lead' => null, 'feed' => []]);
    assert_true(!str_contains($html, '--pt-feed-w'), 'вне пределов — треть, как в прототипе');
    assert_contains('--wrap:1440px', $html, 'без своей ширины — пресет');
});

test('Портал: код страны — по slug, для незнакомой страны — из названия', function (): void {
    assert_same('UZ', Portal::countryCode(['slug' => 'uzbekistan', 'name' => 'Узбекистан']));
    assert_same('МИР', Portal::countryCode(['slug' => 'world', 'name' => 'В мире']), 'на русском — МИР');
    assert_same('МО', Portal::countryCode(['slug' => 'mongolia', 'name' => 'Монголия']));
});

test('Портал: метки стран — коды, флаги или ничего, по настройке «Дизайна»', function (): void {
    ensure_test_db();
    $uz = ['slug' => 'uzbekistan', 'name' => 'Узбекистан'];
    $world = ['slug' => 'world', 'name' => 'В мире'];

    \App\Core\DesignSettings::save(['country_codes' => 'flags']);
    $flag = Portal::countryMark($uz, true);
    assert_contains('<svg class="pt-flag"', $flag, 'флаг вместо кода');
    assert_contains('aria-label="Узбекистан"', $flag, 'флагу без названия рядом нужна подпись');
    assert_contains('aria-hidden="true"', Portal::countryMark($uz), 'рядом с названием флаг — украшение');
    assert_contains('pt-flag--globe', Portal::countryMark($world), '«В мире» — глобус');
    assert_same('МО', Portal::countryMark(['slug' => 'mongolia', 'name' => 'Монголия']), 'страна без флага — код');

    \App\Core\DesignSettings::save(['country_codes' => 'off']);
    assert_same('', Portal::countryMark($uz), 'выключено — пусто');
    assert_same('', Portal::countryCode($uz));

    \App\Core\DesignSettings::save(['country_codes' => 'bogus']);
    assert_same('UZ', Portal::countryMark($uz), 'чужое значение — коды');
});

test('Портал: лента раздела — крупная первая новость, сетка и полоса страниц', function (): void {
    $_SERVER['REQUEST_URI'] = '/news';
    $html = render_view('app/Views/portal/news_index.php', [
        'items' => sample_news_rows(5), 'page' => 1, 'pages' => 3,
        'categories' => [], 'countries' => [], 'section' => null,
        'basePath' => 'news', 'sectionPage' => null,
    ]);
    assert_contains('class="pt-pkg pt-listing__lead-card"', $html);
    assert_same(4, substr_count($html, 'class="pt-ncard"'), 'остальные новости — сеткой');
    assert_contains('class="pt-pager"', $html);
    assert_contains('href="/news?page=2"', $html);
    assert_not_contains('public.min.css', $html);
});

test('Портал: статья — оглавление из заголовков текста и микроразметка', function (): void {
    $_SERVER['REQUEST_URI'] = '/news/probe-news-0';
    $news = sample_news_rows(1)[0] + [
        'content' => '<p>Вступление.</p><h2>Первый раздел</h2><p>Текст.</p><h2>Второй раздел</h2><p>Текст.</p>',
        'meta_title' => '', 'meta_description' => '', 'lead_html' => '', 'key_points' => "Пункт один\nПункт два",
        'hashtags' => '', 'docs' => '[]', 'video_url' => '', 'updated_at' => '2026-07-19 10:00:00', 'lang' => 'ru',
    ];
    $html = render_view('app/Views/portal/news_show.php', [
        'news' => $news, 'gallery' => [], 'related' => [], 'nextNews' => null,
    ]);
    assert_contains('id="sec-1"', $html);
    assert_contains('href="#sec-2"', $html);
    assert_contains('Пункт два', $html);
    assert_contains('"@type":"NewsArticle"', str_replace(' ', '', $html));
    assert_contains('data-pt-article', $html);
});

test('Портал: страница из блоков получает стили блоков портала, а не тему', function (): void {
    $_SERVER['REQUEST_URI'] = '/o-nas';
    $html = render_view('app/Views/portal/page.php', [
        'page' => ['id' => 1, 'title' => 'О нас', 'lead' => 'Лид', 'meta_title' => '', 'meta_description' => '', 'parent_id' => null, 'lang' => 'ru'],
        'content' => '<section class="cms-block cms-block--text"><div class="block-text"><p>Текст</p></div></section>',
        'blockCss' => '', 'sidebar' => null,
    ]);
    assert_contains('/assets/portal/blocks.css', $html);
    assert_contains('class="pt-pagehead__title">О нас', $html);
    assert_contains('class="pt-blocks"', $html);
    assert_not_contains('gov-theme', $html);
});

test('Портал: поиск и альбомы собраны шаблоном портала', function (): void {
    $_SERVER['REQUEST_URI'] = '/search?q=ткань';
    $html = render_view('app/Views/portal/search.php', [
        'query' => 'ткань',
        'results' => [['type' => 'Новость', 'url' => '/news/a', 'title' => 'Ткань года', 'excerpt' => 'Анонс']],
    ]);
    assert_contains('class="pt-results"', $html);
    assert_contains('Ткань года', $html);
    assert_contains('noindex', $html);
    assert_not_contains('public.min.css', $html);

    $_SERVER['REQUEST_URI'] = '/albums';
    $html = render_view('app/Views/portal/albums.php', [
        'albums' => [['slug' => 'expo', 'title' => 'Выставка', 'cover' => '', 'images_count' => 3]],
    ]);
    assert_contains('href="/albums/expo"', $html);
    assert_contains('data-empty', $html);
    assert_not_contains('public.min.css', $html);
});

test('Портал: рекламная зона выводится только включённой и заполненной', function (): void {
    \App\Core\Portal\PortalAds::save([]);
    $cards = Portal::cards(sample_news_rows(5), 'ru');
    $home = ['lead' => $cards[0], 'grid' => [], 'also' => [], 'feed' => $cards, 'picks' => [], 'regions' => [], 'voices' => []];
    $html = portal_home_html($home);
    assert_not_contains('pt-ad', $html, 'выключенная зона не оставляет пустой рамки');

    \App\Core\Portal\PortalAds::save([
        'top' => ['enabled' => '1', 'sponsor' => 'CAITME', 'title' => 'Выставка оборудования', 'url' => 'https://example.org/expo', 'cta' => 'Бейдж'],
        'mid' => ['enabled' => '1', 'title' => 'Без ссылки', 'url' => 'javascript:alert(1)'],
        'feed' => ['enabled' => '1', 'title' => 'Прядильные линии', 'url' => '/expo', 'image' => '/uploads/public/a.jpg', 'sponsor' => 'uztex.uz'],
    ]);
    $html = portal_home_html($home);
    assert_contains('Выставка оборудования', $html);
    assert_contains('rel="sponsored noopener" target="_blank"', $html);
    assert_contains('class="pt-feed__ad"', $html);
    assert_not_contains('javascript:', $html, 'чужая схема ссылки отбрасывается');
    assert_not_contains('Без ссылки', $html, 'зона без ссылки не выводится');
    assert_same(1, substr_count($html, 'class="pt-feed__ad"'), 'объявление в ленте одно');
});

test('Портал: рекламная зона показывается только на отмеченных типах страниц', function (): void {
    $ads = \App\Core\Portal\PortalAds::class;
    $base = ['enabled' => '1', 'title' => 'Баннер', 'url' => 'https://example.org'];
    // Запись без списка страниц получает умолчание: широкий баннер — только главная.
    $ads::save(['mid' => $base]);
    assert_true($ads::zone('mid', 'home') !== null);
    assert_true($ads::zone('mid', 'news_show') === null);
    // Отмеченные страницы; место, которого у зоны нет, отбрасывается.
    $ads::save(['mid' => $base + ['pages' => ['', 'news_index', 'news_show', 'other']]]);
    assert_true($ads::zone('mid', 'home') === null);
    assert_true($ads::zone('mid', 'news_show') !== null);
    assert_same(['news_index', 'news_show'], $ads::all()['mid']['pages']);
    // Ни одной отметки — зона нигде, а не «как по умолчанию».
    $ads::save(['top' => $base + ['pages' => ['']]]);
    assert_true($ads::zone('top', 'home') === null);

    $ads::save(['mid' => $base + ['pages' => ['news_index']]]);
    $_SERVER['REQUEST_URI'] = '/news';
    $html = render_view('app/Views/portal/news_index.php', [
        'items' => sample_news_rows(5), 'page' => 1, 'pages' => 1,
        'categories' => [], 'countries' => [], 'section' => null, 'basePath' => 'news', 'sectionPage' => null,
    ]);
    assert_contains('pt-ad--mid', $html, 'баннер встаёт между первой новостью и сеткой');
});

test('Портал: креативов в зоне несколько, у каждого свой период', function (): void {
    $ads = \App\Core\Portal\PortalAds::class;
    $now = (int) \App\Core\DateFormatter::format('2026-11-15 12:00', 'U');
    $ads::save(['top' => [
        'enabled' => '1', 'rotate' => 'interval', 'interval' => '2', 'pages' => ['home'],
        'items' => [
            ['title' => 'Прошедшая', 'url' => '/a', 'from' => '2026-10-01T00:00', 'to' => '2026-11-01T00:00'],
            ['title' => 'Текущая', 'url' => '/b', 'to' => '2026-12-01T00:00'],
            ['title' => 'Будущая', 'url' => '/c', 'from' => '2026-11-20T09:00'],
            ['title' => '', 'url' => ''],
        ],
    ]]);
    $saved = $ads::all()['top'];
    assert_same(3, count($saved['items']), 'пустая строка репитера не креатив');
    assert_same(5, $saved['interval'], 'интервал не меньше пяти секунд');
    assert_same('2026-11-20 09:00', $saved['items'][2]['from']);
    $zone = $ads::zone('top', 'home', $now);
    assert_true($zone !== null);
    assert_same(['Текущая', 'Будущая'], array_column($zone['items'], 'title'), 'закончившийся креатив не выводится');
    assert_same([true, false], array_column($zone['items'], 'shown'), 'без скрипта виден идущий сейчас');

    // Запись старше ротации: один креатив прямо в зоне.
    \App\Models\Setting::set($ads::SETTING, json_encode(['mid' => ['enabled' => true, 'title' => 'Старый баннер', 'url' => '/old']]));
    assert_same('Старый баннер', $ads::all()['mid']['items'][0]['title']);

    $ads::save(['top' => ['enabled' => '1', 'items' => [
        ['title' => 'Первый', 'url' => '/1'], ['title' => 'Второй', 'url' => '/2'],
    ]]]);
    $cards = Portal::cards(sample_news_rows(2), 'ru');
    $html = portal_home_html(['lead' => $cards[0], 'grid' => [], 'also' => [], 'feed' => $cards, 'picks' => [], 'regions' => [], 'voices' => []]);
    assert_same(2, substr_count($html, 'data-ad="top"'), 'печатаются все креативы зоны');
    assert_same(1, substr_count($html, 'data-ad="top" data-ad-rotate="load" data-ad-interval="15" hidden'), 'виден один');
});

test('Портал: партнёрский материал помечен на карточке и в статье', function (): void {
    $rows = sample_news_rows(2);
    $rows[0]['is_partner'] = 1;
    $cards = Portal::cards($rows, 'ru');
    assert_true($cards[0]['partner'] && !$cards[1]['partner']);
    $html = render_view('app/Views/portal/_tags.php', ['tagCard' => $cards[0], 'tagDate' => false]);
    assert_contains('pt-sponsored', $html);
    assert_contains('Партнёрский материал', $html);
});

test('Портал: статья сохраняет аудио, хронологию, источник, мероприятие и пресс-релиз', function (): void {
    $_SERVER['REQUEST_URI'] = '/news/probe-news-0';
    $news = sample_news_rows(1)[0] + [
        'content' => '<p>Текст.</p>', 'meta_title' => '', 'meta_description' => '', 'lead_html' => '', 'key_points' => '',
        'hashtags' => '', 'docs' => '[]', 'video_url' => 'https://example.org/clip.mp4', 'updated_at' => '2026-07-19 10:00:00', 'lang' => 'ru',
        'audio_url' => '/uploads/public/podcast.mp3', 'audio_title' => 'Подкаст выпуска',
        'source_note' => 'Источник: пресс-служба', 'event_meta' => "Дата: 20 ноября\nМесто: Ташкент",
        'timeline_json' => '[{"date":"2026","title":"Запуск фабрики","text":"Первая очередь"}]',
        'press_release_url' => '/uploads/public/release.pdf', 'poll_question' => '', 'poll_options_json' => '',
    ];
    $html = render_view('app/Views/portal/news_show.php', ['news' => $news, 'gallery' => [], 'related' => [], 'nextNews' => null]);
    assert_contains('<audio src="/uploads/public/podcast.mp3"', $html);
    assert_contains('Подкаст выпуска', $html);
    assert_contains('<video class="pt-art__video-file" src="https://example.org/clip.mp4"', $html, 'ролик-файл играет встроенный плеер');
    assert_contains('Запуск фабрики', $html);
    assert_contains('Источник: пресс-служба', $html);
    assert_contains('<dt>Место</dt><dd>Ташкент</dd>', $html);
    assert_contains('href="/uploads/public/release.pdf"', $html);
});

test('Портал: снимки статьи идут галереей с миниатюрами, а не сеткой', function (): void {
    $_SERVER['REQUEST_URI'] = '/news/probe-news-0';
    $news = sample_news_rows(1)[0];
    $news = array_merge($news, [
        'image' => '/uploads/public/cover.jpg', 'content' => '<p>Текст.</p>', 'meta_title' => '', 'meta_description' => '',
        'lead_html' => '', 'key_points' => '', 'hashtags' => '', 'docs' => '[]', 'video_url' => '', 'updated_at' => '2026-07-19 10:00:00', 'lang' => 'ru',
    ]);
    $gallery = [
        ['path' => '/uploads/public/cover.jpg', 'caption' => 'Обложка', 'credit' => ''],
        ['path' => '/uploads/public/two.jpg', 'caption' => 'Цех', 'credit' => 'Пресс-служба'],
        ['path' => '/uploads/public/three.jpg', 'caption' => '', 'credit' => ''],
    ];
    $html = render_view('app/Views/portal/news_show.php', ['news' => $news, 'gallery' => $gallery, 'related' => [], 'nextNews' => null]);
    assert_contains('data-pt-gallery', $html);
    assert_same(3, substr_count($html, 'class="pt-gal__slide"'), 'обложка первым кадром, затем остальные');
    assert_same(3, substr_count($html, 'data-pt-gal-thumb='), 'у каждого кадра миниатюра');
    assert_contains('Цех Пресс-служба', $html);
    assert_contains('href="/uploads/public/two.jpg" data-pt-gal-zoom', $html, 'кадр без скрипта ведёт на файл');
});

test('Портал: ссылки языкового меню переписывают запомненный язык', function (): void {
    $active = array_map(static fn (array $l): string => (string) $l['code'], \App\Models\Language::site());
    if (count($active) < 2) {
        return;
    }
    $_SERVER['REQUEST_URI'] = '/';
    $html = portal_home_html(['lead' => null, 'feed' => []]);
    // Без ?_lang= ссылка на основной язык уводила обратно на язык из cookie.
    assert_contains('?' . \App\Core\LocalePreference::QUERY . '=ru"', $html);
});

test('Портал: главная собирается из блоков «Секция портала», когда они стоят на странице', function (): void {
    ensure_test_db();
    $_SERVER['REQUEST_URI'] = '/';
    $pdo = \App\Core\Database::pdo();
    $pdo->prepare("INSERT INTO pages (title, slug, status, lang, entity_type, created_at) VALUES ('Главная', :s, 'published', 'ru', 'page', NOW())")
        ->execute([':s' => 'home-' . bin2hex(random_bytes(3))]);
    $pageId = (int) $pdo->lastInsertId();
    \App\Models\Block::create($pageId, 'ru', 'text', 'Старый блок', ['content' => '<p>x</p>'], '');

    $blocks = static fn (): array => \App\Models\Block::forPage($pageId, 'ru', true);
    assert_false(\App\Core\Portal\PortalHome::usesBlocks($blocks()), 'прежние блоки демо-главной не переводят её на конструктор');

    assert_same(count(\App\Core\Portal\Portal::DEFAULT_SECTIONS), \App\Core\Portal\PortalHome::seed($pageId, 'ru'), 'добавлены все секции');
    assert_true(\App\Core\Portal\PortalHome::usesBlocks($blocks()), 'с секциями главная из конструктора');
    assert_same(1 + count(\App\Core\Portal\Portal::DEFAULT_SECTIONS), count($blocks()), 'прежний блок остался без просьбы убрать');

    \App\Core\Portal\PortalHome::seed($pageId, 'ru', true);
    assert_same(count(\App\Core\Portal\Portal::DEFAULT_SECTIONS), count($blocks()), 'с «убрать прежние» — только секции');

    $html = render_view('templates/blocks/portal_section.php', [
        'data' => ['section' => 'lead', 'heading' => 'Свежее', 'limit' => 0],
        'blockId' => 1,
    ]);
    assert_contains('pt-home-top', $html, 'секция печатает разметку главной');
    assert_contains('Свежее', $html, 'свой заголовок секции');
    $sub = render_view('templates/blocks/portal_section.php', [
        'data' => ['section' => 'subscribe', 'heading' => '', 'limit' => 0],
        'blockId' => 2,
    ]);
    assert_contains('pt-subscribe', $sub, 'подписка');
});

test('Портал: элементы прототипа — цифры, вкладки ленты, номера, факт страны, автор, видео', function (): void {
    $cards = Portal::cards(sample_news_rows(6), 'ru');
    $sec = ['lead' => $cards[0], 'grid' => [], 'also' => [], 'feed' => $cards, 'feed_top' => array_slice($cards, 0, 2)];
    $main = render_view('app/Views/portal/_home_main.php', ['sec' => $sec, 'secTitle' => '', 'secFacts' => [['value' => '+18,0%', 'caption' => 'Рост экспорта']]]);
    assert_contains('class="pt-kpi"><strong>+18,0%</strong><span>Рост экспорта</span>', $main, 'ключевые цифры под «Также»');

    $feed = render_view('app/Views/portal/_home_feed.php', ['sec' => $sec, 'secTitle' => '', 'secUid' => 'b1']);
    assert_contains('data-pt-tabs', $feed, 'вкладки «Последние / Главные»');
    assert_contains('id="pt-feed-top-b1" role="tabpanel" aria-labelledby="pt-feed-tab-top-b1" hidden', $feed, 'вкладка «Главные» без скрипта скрыта');
    assert_same(1, substr_count($feed, 'class="is-hot"'), 'свежая новость подсвечена');

    $picks = render_view('app/Views/portal/_home_picks.php', ['sec' => ['picks' => array_slice($cards, 0, 2)], 'secTitle' => '']);
    assert_contains('<span class="pt-pcard__num" aria-hidden="true">02</span>', $picks, 'номера подборки');

    $regions = render_view('app/Views/portal/_home_regions.php', ['sec' => ['regions' => [[
        'fact' => '+18% экспорт', 'code' => 'UZ', 'mark' => 'UZ', 'name' => 'Узбекистан', 'url' => '/c/uz', 'items' => array_slice($cards, 0, 2),
    ]]], 'secTitle' => '']);
    assert_contains('<span class="pt-region__fact">+18% экспорт</span>', $regions, 'факт на фото страны');

    $rows = sample_news_rows(1);
    $rows[0] += ['author_name' => 'Дильноза Каримова', 'author_role' => 'Главный редактор', 'author_photo' => ''];
    $voices = render_view('app/Views/portal/_home_voices.php', ['sec' => ['voices' => ['title' => 'Точка зрения', 'url' => '/x', 'items' => Portal::cards($rows, 'ru')]], 'secTitle' => '']);
    assert_contains('<strong>Дильноза Каримова</strong><span class="pt-meta">Главный редактор</span>', $voices, 'автор колонки');

    $media = render_view('app/Views/portal/_home_media.php', ['sec' => ['media' => [
        ['kind' => 'video', 'title' => 'Ролик', 'url' => 'https://youtu.be/x', 'external' => true, 'cover' => '', 'duration' => '23:29', 'source' => 'YouTube', 'date' => '2026-11-10'],
        ['kind' => 'podcast', 'title' => 'Выпуск', 'url' => '/news/p', 'external' => false, 'cover' => '', 'duration' => '', 'source' => '', 'date' => '2026-11-09'],
    ]], 'secTitle' => 'Made in Uzbekistan', 'secCta' => ['title' => 'Студия', 'note' => '', 'text' => 'Предложить тему', 'url' => 'mailto:a@b.uz']]);
    assert_contains('Made in Uzbekistan', $media);
    assert_contains('target="_blank" rel="noopener"', $media, 'ролик открывается на YouTube');
    assert_contains('data-pt-media-tabs', $media, 'вкладки, когда видов выпусков два');
    assert_contains('pt-media__wave', $media, 'подкаст — волной');
    assert_contains('href="mailto:a@b.uz"', $media, 'плашка студии');
    assert_same('', trim(render_view('app/Views/portal/_home_media.php', ['sec' => ['media' => []], 'secTitle' => ''])), 'без выпусков секции нет');
});

test('Портал: Instagram-ролики — вертикальная полоса, ролики первыми', function (): void {
    ensure_test_db();
    \App\Models\Setting::set('instagram_feed_posts', json_encode([
        ['id' => '1', 'type' => 'IMAGE', 'caption' => 'Фото дня', 'title' => 'Фото дня', 'permalink' => 'https://www.instagram.com/p/AAA/', 'image' => '/uploads/public/a.jpg', 'timestamp' => ''],
        ['id' => '2', 'type' => 'VIDEO', 'caption' => 'Ролик с фабрики', 'title' => 'Ролик с фабрики', 'permalink' => 'https://www.instagram.com/reel/BBB/', 'image' => '/uploads/public/b.jpg', 'timestamp' => ''],
    ]));
    $reels = Portal::reels(8);
    assert_same(['VIDEO', 'IMAGE'], array_column($reels, 'type'), 'ролики первыми, фото добирают полосу');
    $html = render_view('app/Views/portal/_home_reels.php', ['sec' => ['reels' => $reels], 'secTitle' => '']);
    assert_contains('class="pt-reels__row" tabindex="0"', $html, 'полоса доступна с клавиатуры');
    assert_contains('href="https://www.instagram.com/reel/BBB/" target="_blank" rel="noopener noreferrer"', $html);
    assert_same(1, substr_count($html, 'pt-reel__play'), 'значок ролика только у видео');
    assert_same('', trim(render_view('app/Views/portal/_home_reels.php', ['sec' => ['reels' => []], 'secTitle' => ''])), 'без публикаций секции нет');
});

test('Портал: шапка слушает конструктор шапки — знак, меню, кнопки, переключатели', function (): void {
    ensure_test_db();
    $home = ['lead' => null, 'grid' => [], 'also' => [], 'feed' => [], 'picks' => [], 'regions' => [], 'voices' => []];
    $html = portal_home_html($home);
    assert_contains('class="pt-countries"', $html, 'по умолчанию полоса стран есть');
    assert_contains('data-pt-search aria-label', $html);
    // WCAG 2.5.3: имя логотипа и меню языков содержит видимый текст — оно и есть текст.
    assert_true(preg_match('/<a class="pt-logo"[^>]*aria-label/', $html) === 0, 'имя логотипа не подменяет подпись');
    assert_contains('на главную</span>', $html, 'диктор слышит, куда ведёт логотип');
    assert_true(preg_match('/<summary class="pt-btn"[^>]*aria-label/', $html) === 0, 'имя меню языков содержит видимый код');
    assert_not_contains('pt-btn--live', $html, 'без ссылки кнопки «Онлайн» нет');

    $cfg = \App\Core\HeaderConfig::get();
    $cfg['portal'] = ['tagline' => 'Своя подпись', 'live_url' => '/live', 'live_text' => 'Эфир', 'nav' => 'menu',
        'show_countries' => false, 'show_date' => true, 'show_lang' => true, 'show_search' => false, 'show_theme' => false];
    $cfg['cta'] = ['enabled' => true, 'text' => 'Реклама', 'url' => '/ads', 'style' => 'filled'] + (array) $cfg['cta'];
    \App\Core\HeaderConfig::save($cfg);
    $html = portal_home_html($home);
    assert_contains('Своя подпись', $html, 'подпись в плашке');
    assert_contains('href="/live"', $html);
    assert_contains('Эфир', $html, 'кнопка «Онлайн» со своим текстом');
    assert_contains('class="pt-btn pt-btn--cta" href="/ads"', $html, 'кнопка CTA');
    assert_not_contains('class="pt-countries"', $html, 'полосу стран можно скрыть');
    assert_not_contains('data-pt-search aria-label', $html, 'поиск можно скрыть');
    assert_not_contains('data-pt-theme', $html, 'тему можно скрыть');
    assert_contains('aria-label="Меню"', $html, 'меню шапки — основное меню');

    $saved = \App\Core\HeaderConfig::get()['portal'];
    assert_same(false, $saved['show_countries']);
    assert_same('menu', $saved['nav']);
    \App\Core\HeaderConfig::save(['portal' => ['nav' => 'evil', 'logo_mode' => 'x']]);
    $saved = \App\Core\HeaderConfig::get()['portal'];
    assert_same(['rubrics', 'auto', true], [$saved['nav'], $saved['logo_mode'], $saved['show_countries']], 'чужое значение — умолчание, запись без переключателя — включено');

    // Знак: загруженный логотип берётся сам, подпись остаётся под ним;
    // прежнее `text` (умолчание формы) читается как «логотип, если есть».
    Setting::set('logo_url', '/uploads/public/logo.svg');
    \App\Core\HeaderConfig::save(['portal' => ['logo_mode' => 'text', 'tagline' => 'Подпись под знаком']]);
    assert_same('auto', \App\Core\HeaderConfig::get()['portal']['logo_mode']);
    $html = portal_home_html($home);
    assert_contains('class="pt-logo__img" src="/uploads/public/logo.svg"', $html, 'логотип сайта в плашке');
    assert_contains('Подпись под знаком', $html, 'подпись в плашке при логотипе');
    $cfg = \App\Core\HeaderConfig::get();
    $cfg['logo_light'] = '/uploads/public/logo-light.svg';
    \App\Core\HeaderConfig::save($cfg);
    assert_contains('src="/uploads/public/logo-light.svg"', portal_home_html($home), 'на плашке светлый логотип первым');
    $cfg['portal']['logo_mode'] = 'wordmark';
    \App\Core\HeaderConfig::save($cfg);
    assert_not_contains('pt-logo__img', portal_home_html($home), 'всегда текстом — по выбору');

    // Подпись переводится: своя строка языка, без неё — подпись основного языка.
    $cfg['portal']['tagline_by_lang'] = ['uz' => 'Ўзбекча имзо', 'xx-bad' => 'мусор'];
    \App\Core\HeaderConfig::save($cfg);
    $saved = \App\Core\HeaderConfig::get()['portal']['tagline_by_lang'];
    assert_same('Ўзбекча имзо', $saved['uz'] ?? '', 'перевод подписи сохраняется');
    assert_true(!isset($saved['xx-bad']), 'чужой код языка отбрасывается');
    \App\Core\Locale::set('uz');
    assert_contains('Ўзбекча имзо', portal_home_html($home), 'подпись на языке страницы');
    \App\Core\Locale::set('ru');
    assert_contains('Подпись под знаком', portal_home_html($home), 'основной язык — своя подпись');
    Setting::set('logo_url', '');
});

test('Портал: подвал собирается из колонок конструктора', function (): void {
    ensure_test_db();
    \App\Core\FooterConfig::save(['columns' => [
        ['heading' => '', 'widget' => 'about', 'text' => '<p>Деловое издание</p>'],
        ['heading' => 'Связь', 'widget' => 'contacts', 'widget2' => 'subscribe'],
        ['heading' => 'Мой текст', 'widget' => 'text', 'text' => '<p>Свой блок</p>'],
    ], 'bottom' => '© {year} Тест', 'bottom_links' => [['label' => 'Правила', 'url' => '/rules']]]);
    \App\Models\Setting::set('contact_phone', '+998 71 200 00 00');
    $html = render_view('app/Views/portal/_bottom.php', []);
    assert_contains('pt-foot__grid--c3', $html, 'колонок столько, сколько в конструкторе');
    assert_contains('Деловое издание', $html);
    assert_contains('href="tel:+998712000000"', $html, 'контакты');
    assert_contains('class="pt-foot__subscribe"', $html, 'второй виджет колонки');
    assert_contains('Свой блок', $html);
    assert_contains('Правила', $html, 'ссылки нижней строки');
    assert_not_contains('>Рубрики<', $html, 'колонка, которой нет в конструкторе, не печатается');

    \App\Core\FooterConfig::save(['style' => 'minimal', 'columns' => [['heading' => '', 'widget' => 'about']]]);
    $html = render_view('app/Views/portal/_bottom.php', []);
    assert_not_contains('pt-foot__grid', $html, '«Минимальный» — только нижняя строка');
    assert_contains('pt-foot__bottom', $html);
    assert_same(['about', 'rubrics', 'countries', 'menu'], array_column(\App\Core\FooterConfig::DEFAULTS['columns'], 'widget'), 'набор по умолчанию — как в прототипе');
});

test('Портал: главное, лента и партнёрские материалы — отдельные секции', function (): void {
    $cards = Portal::cards(sample_news_rows(10), 'ru');
    $sec = ['lead' => $cards[0], 'grid' => array_slice($cards, 1, 3), 'also' => [], 'feed' => array_slice($cards, 0, 5)];
    $feed = render_view('app/Views/portal/_home_feed.php', ['sec' => $sec, 'secTitle' => 'Свежее', 'secUid' => 'b7']);
    assert_contains('pt-feed-solo', $feed, 'лента своей обёрткой');
    assert_contains('Свежее', $feed, 'свой заголовок у отдельной ленты');
    assert_contains('id="pt-feed-title-b7"', $feed, 'id заголовка не совпадает у двух блоков');
    assert_same(5, substr_count($feed, 'pt-feed__stamp'), 'длина ленты — из данных секции');
    assert_not_contains('pt-pkg', $feed, 'в ленте нет главного');

    $main = render_view('app/Views/portal/_home_main.php', ['sec' => $sec, 'secTitle' => '']);
    assert_contains('pt-home-main', $main);
    assert_contains('pt-pkg', $main);
    assert_not_contains('pt-feed__list', $main, 'в главном нет ленты');

    $lead = render_view('app/Views/portal/_home_lead.php', ['sec' => $sec, 'secTitle' => '']);
    assert_contains('pt-home-top', $lead);
    assert_not_contains('pt-feed-solo', $lead, 'внутри общей секции у частей нет своих обёрток');

    $rows = sample_news_rows(2);
    $rows[0]['is_partner'] = 1;
    $partners = render_view('app/Views/portal/_home_partners.php', ['sec' => ['partners' => Portal::cards($rows, 'ru')], 'secTitle' => '']);
    assert_contains('Партнёрские материалы', $partners);
    assert_contains('pt-sponsored', $partners);
    assert_same('', trim(render_view('app/Views/portal/_home_partners.php', ['sec' => ['partners' => []], 'secTitle' => ''])), 'пустая секция не печатается');
    assert_true(array_diff(\App\Core\Portal\Portal::DEFAULT_SECTIONS, array_keys(\App\Core\Portal\Portal::SECTIONS)) === [], 'умолчание — из объявленных секций');
});

test('Портал: сохранение «Дизайна» не перекрашивает сайт, подложка логотипа — своя настройка', function (): void {
    ensure_test_db();
    reset_design_state();
    \App\Core\Database::pdo()->exec("DELETE FROM settings WHERE `key` IN ('color_primary','color_accent','design_custom_color_primary','design_custom_color_accent','design_logo_plate','design_palette')");
    Setting::forgetCache();
    $before = portal_home_html(['lead' => null, 'feed' => []]);
    assert_contains('--brand:' . \App\Core\DesignSettings::DEFAULT_ACCENT, $before, 'умолчание портала');

    // Форма присылает то, что показывает: цвета из customAppearance().
    $shown = \App\Core\DesignSettings::customAppearance();
    \App\Core\DesignSettings::save(['palette' => 'custom', 'container' => 'wide', 'color_primary' => $shown['color_primary'], 'color_accent' => $shown['color_accent']]);
    Setting::forgetCache();
    $after = portal_home_html(['lead' => null, 'feed' => []]);
    assert_contains('--brand:' . \App\Core\DesignSettings::DEFAULT_ACCENT . ';--brand-deep:' . \App\Core\DesignSettings::DEFAULT_PRIMARY, $after, 'сохранение ширины не трогает цвета');

    \App\Core\DesignSettings::save(['logo_plate' => '#123456']);
    Setting::forgetCache();
    assert_contains('--logo-plate:#123456', portal_home_html(['lead' => null, 'feed' => []]), 'свой цвет подложки');
    \App\Core\DesignSettings::save(['logo_plate' => '#123456', 'logo_plate_off' => '1']);
    Setting::forgetCache();
    assert_true(!str_contains(portal_home_html(['lead' => null, 'feed' => []]), '--logo-plate'), '«как основной цвет» — переменной нет');
});

test('Портал: котировки сырья — ручной ввод, изменение считается от прежнего значения', function (): void {
    ensure_test_db();
    \App\Core\Database::pdo()->exec("DELETE FROM settings WHERE `key` = 'market_quotes'");
    Setting::forgetCache();
    $mq = \App\Core\Portal\MarketQuotes::class;
    assert_same([], $mq::current('ru'), 'без цифр строк на сайте нет');

    $row = ['names' => ['ru' => 'Хлопок ICE', 'uz' => 'Пахта ICE'], 'unit' => '¢/lb', 'value' => '70'];
    $mq::save([$row, ['names' => ['ru' => ''], 'value' => '']], 'ICE', strtotime('2026-11-10 12:00'));
    Setting::forgetCache();
    $first = $mq::current('ru');
    assert_same(1, count($first), 'пустая строка отброшена');
    assert_same(null, $first[0]['change'], 'первое значение — без изменения');

    $mq::save([['value' => '71,75'] + $row], 'ICE', strtotime('2026-11-15 12:00'));
    Setting::forgetCache();
    $q = $mq::current('uz')[0];
    assert_same('Пахта ICE', $q['name'], 'название на языке страницы');
    assert_same('2026-11-15', $q['updated']);
    assert_true(abs((float) $q['change'] - 2.5) < 0.001, 'изменение от прежних 70');
    $mq::save([['value' => '71,75'] + $row], 'ICE', strtotime('2026-11-16 12:00'));
    Setting::forgetCache();
    assert_same('2026-11-15', $mq::current('en', 'ru')[0]['updated'], 'неизменная цифра не сдвигает дату');
    assert_same('Хлопок ICE', $mq::current('en', 'ru')[0]['name'], 'нет перевода — основной язык');

    $html = render_view('app/Views/portal/_home_rates.php', ['sec' => ['rates' => null, 'quotes' => $mq::current('ru'), 'quotes_source' => 'ICE'], 'secTitle' => '']);
    assert_contains('Хлопок ICE', $html);
    assert_contains("71,75", $html);
    assert_contains('pt-fx__chg--up', $html);
    // Направление — стрелкой и словом для диктора, число — без знака.
    assert_contains('<span class="pt-visually-hidden">рост</span> 2,5', $html);
    assert_contains('Источник: ICE', $html);
    assert_same('', trim(render_view('app/Views/portal/_home_rates.php', ['sec' => ['rates' => null, 'quotes' => []], 'secTitle' => ''])), 'нечего показать — секции нет');
});

test('Курсы ЦБ без cron: обновление после ответа — по сроку копии и не чаще попытки', function (): void {
    ensure_test_db();
    \App\Core\Database::pdo()->exec("DELETE FROM settings WHERE `key` IN ('currency_rates','currency_rates_attempt')");
    Setting::forgetCache();
    $cr = \App\Core\CurrencyRates::class;
    $now = 1_800_000_000;
    assert_true($cr::isDue($now), 'копии нет — пора');

    Setting::set('currency_rates', json_encode(['date' => '15.11.2026', 'rates' => ['UZS' => 12000], 'fetched_at' => $now - 3600]));
    Setting::forgetCache();
    assert_true(!$cr::isDue($now), 'свежая копия — не пора');
    assert_same($now - 3600, $cr::fetchedAt());

    Setting::set('currency_rates', json_encode(['date' => '15.11.2026', 'rates' => ['UZS' => 12000], 'fetched_at' => $now - $cr::REFRESH_AFTER - 1]));
    Setting::set('currency_rates_attempt', (string) ($now - 600));
    Setting::forgetCache();
    assert_true(!$cr::isDue($now), 'недавняя попытка — ЦБ не дёргаем');
    Setting::set('currency_rates_attempt', (string) ($now - 7200));
    Setting::forgetCache();
    assert_true($cr::isDue($now), 'копия устарела, попытка давно — пора');

    // Из консоли (тесты, импорт) наружу не ходим: обновление после ответа — только веб.
    $cr::afterResponse();
    assert_same(false, (new \ReflectionProperty($cr, 'scheduled'))->getValue());
});

test('Погода в шапке портала: копия Open-Meteo, город из конструктора, без копии — ничего', function (): void {
    ensure_test_db();
    reset_design_state();
    \App\Core\Database::pdo()->exec("DELETE FROM settings WHERE `key` IN ('weather_current','weather_attempt','header_config')");
    Setting::forgetCache();
    $w = \App\Core\Weather::class;
    $now = 1_800_000_000;
    assert_same(null, $w::current('tashkent', $now), 'копии нет — погоды нет');
    assert_true($w::isDue($now));

    // Ответ на список координат — массив по городам в порядке CITIES.
    $rows = [];
    foreach (array_keys($w::CITIES) as $i => $key) {
        $rows[] = ['current' => ['temperature_2m' => $i === 0 ? 13.6 : -2.4, 'weather_code' => $i === 0 ? 0 : 71]];
    }
    $parsed = $w::parse((string) json_encode($rows));
    assert_same(['temp' => 13.6, 'code' => 0], $parsed['tashkent']);
    assert_same(71, $parsed['bishkek']['code']);
    assert_same(null, $w::parse('{"error":true}'), 'чужой ответ не принимается');
    assert_contains('latitude=41.3111%2C43.238', $w::requestUrl());

    Setting::set('weather_current', json_encode(['cities' => $parsed, 'fetched_at' => $now - 600]));
    Setting::forgetCache();
    assert_true(!$w::isDue($now), 'свежая копия — не пора');
    $t = $w::current('tashkent', $now);
    assert_same(['city' => 'Ташкент', 'temp' => 14, 'icon' => 'sun', 'label' => 'Ясно'], $t);
    assert_same('−2°', $w::format($w::current('bishkek', $now)['temp']));
    assert_same('snowflake', $w::current('bishkek', $now)['icon']);
    assert_same('Ташкент', $w::current('нет-такого', $now)['city'], 'незнакомый город — умолчание');
    assert_same(null, $w::current('tashkent', $now + 7 * 3600), 'устаревшая копия не показывается');

    $html = portal_home_html(['lead' => null, 'feed' => []]);
    if (str_contains($html, 'pt-countries')) {
        // Шапка печатается на текущем времени: подставим свежую копию.
        Setting::set('weather_current', json_encode(['cities' => $parsed, 'fetched_at' => time()]));
        Setting::forgetCache();
        $html = portal_home_html(['lead' => null, 'feed' => []]);
        assert_contains('pt-countries__weather', $html);
        assert_contains('+14°', $html);
        \App\Core\HeaderConfig::save(['portal' => ['show_weather' => false]]);
        Setting::forgetCache();
        assert_true(!str_contains(portal_home_html(['lead' => null, 'feed' => []]), 'pt-countries__weather'), 'переключатель выключает погоду');
    }
    assert_same('bishkek', \App\Core\HeaderConfig::normalize(['portal' => ['weather_city' => 'bishkek']])['portal']['weather_city']);
    assert_same('tashkent', \App\Core\HeaderConfig::normalize(['portal' => ['weather_city' => 'x']])['portal']['weather_city']);
});

function portal_event_type(): array
{
    return [
        'type' => ['id' => 1, 'slug' => 'meropriyatiya', 'name' => 'Мероприятия', 'description' => '', 'root_url' => 0],
        'fields' => [
            ['name' => 'event_date', 'label' => 'Дата проведения', 'field_type' => 'date'],
            ['name' => 'event_end_date', 'label' => 'Дата окончания', 'field_type' => 'date'],
            ['name' => 'location', 'label' => 'Место проведения', 'field_type' => 'text'],
            ['name' => 'summary', 'label' => 'Описание', 'field_type' => 'textarea'],
        ],
    ];
}

test('Портал: реклама на мероприятиях — своё место, и прежние записи о нём узнают', function (): void {
    $ads = \App\Core\Portal\PortalAds::class;
    $base = ['enabled' => '1', 'title' => 'Баннер', 'url' => 'https://example.org'];
    $ads::save(['top' => $base, 'article' => $base]);
    assert_true($ads::zone('top', 'catalog') !== null, 'растяжка по умолчанию идёт и на мероприятиях');
    assert_true($ads::zone('article', 'catalog') !== null, 'колонка 300×250 — и у записи мероприятия');
    assert_true($ads::zone('mid', 'catalog') === null);

    // Запись, сохранённая до появления места: о мероприятиях она не решала,
    // поэтому получает умолчание зоны, а не «нигде».
    \App\Models\Setting::set($ads::SETTING, json_encode(['top' => $base + ['pages' => ['home', 'news_index', 'news_show', 'other']]]));
    assert_same(['home', 'news_index', 'news_show', 'catalog', 'other'], $ads::all()['top']['pages']);
    // Сохранённое формой — решение о каждом месте: снятая отметка остаётся снятой.
    $ads::save(['top' => $base + ['pages' => ['home', 'other']]]);
    assert_same(['home', 'other'], $ads::all()['top']['pages']);
    assert_true($ads::zone('top', 'catalog') === null);
});

test('Портал: раздел мероприятий — дата на плитке, срок словами, баннер после третьей записи', function (): void {
    $_SERVER['REQUEST_URI'] = '/catalog/meropriyatiya';
    $_GET = [];
    \App\Core\Portal\PortalAds::save(['mid' => ['enabled' => '1', 'title' => 'Выставка CAITME', 'url' => '/expo', 'pages' => ['catalog']]]);
    $entries = [];
    for ($i = 0; $i < 4; $i++) {
        $entries[] = ['id' => $i + 1, 'slug' => 'ev-' . $i, 'title' => 'Событие ' . $i, 'created_at' => '2026-06-01 10:00:00', 'is_archived' => $i === 3,
            'data' => ['event_date' => '2026-07-1' . $i, 'event_end_date' => $i === 0 ? '2026-07-12' : '', 'location' => 'Ташкент', 'summary' => 'Описание']];
    }
    $html = render_view('app/Views/portal/catalog.php', portal_event_type() + [
        'entries' => $entries, 'q' => '', 'sort' => 'new', 'page' => 1, 'pages' => 2, 'total' => 5, 'hasDeadline' => false,
    ]);
    assert_contains('<time class="pt-catcard__date" datetime="2026-07-10">', $html);
    assert_contains('10–12 июля 2026 г.', $html, 'многодневное — срок словами');
    assert_not_contains('Дата окончания', $html);
    assert_same(1, substr_count($html, 'pt-catcard--past'), 'прошедшее приглушено');
    assert_contains('Завершено', $html);
    assert_contains('class="pt-cat__ad"', $html);
    assert_true(strpos($html, 'Событие 2') < strpos($html, 'Выставка CAITME') && strpos($html, 'Выставка CAITME') < strpos($html, 'Событие 3'), 'баннер — после третьей записи');
    assert_contains('href="/catalog/meropriyatiya?page=2"', $html);
    assert_contains('href="/calendar"', $html);
    assert_not_contains('public.min.css', $html);

    \App\Core\Portal\PortalAds::save([]);
    $html = render_view('app/Views/portal/catalog.php', portal_event_type() + [
        'entries' => $entries, 'q' => '', 'sort' => 'new', 'page' => 1, 'pages' => 1, 'total' => 4, 'hasDeadline' => false,
    ]);
    assert_not_contains('pt-cat__ad', $html, 'выключенная зона не оставляет пустого пункта');
});

test('Портал: страница мероприятия — карточка «О мероприятии», реклама колонки и Event', function (): void {
    $_SERVER['REQUEST_URI'] = '/catalog/meropriyatiya/forum';
    \App\Core\Portal\PortalAds::save(['article' => ['enabled' => '1', 'title' => 'Реклама колонки', 'url' => '/ad']]);
    $html = render_view('app/Views/portal/catalog_entry.php', portal_event_type() + [
        'entry' => ['id' => 9, 'slug' => 'forum', 'title' => 'Текстильный форум', 'created_at' => '2026-06-01 10:00:00',
            'data' => ['event_date' => '2026-09-12', 'event_end_date' => '2026-09-14', 'location' => 'Ташкент', 'summary' => '<p>Программа форума</p>']],
    ]);
    assert_contains('О мероприятии', $html);
    assert_contains('<dt>Даты проведения</dt><dd>12–14 сентября 2026 г.</dd>', $html);
    assert_contains('<dt>Место проведения</dt><dd>Ташкент</dd>', $html);
    assert_contains('Программа форума', $html);
    assert_contains('Реклама колонки', $html);
    assert_contains('"endDate":"2026-09-14"', str_replace(' ', '', $html));
    assert_not_contains('public.min.css', $html);
});

test('Портал: календарь — многодневное в каждом дне, в списке месяца один раз', function (): void {
    $_SERVER['REQUEST_URI'] = '/calendar';
    $type = portal_event_type()['type'];
    $event = ['id' => 5, 'slug' => 'expo', 'title' => 'Выставка', 'data' => ['event_date' => '2026-07-10', 'event_end_date' => '2026-07-12', 'location' => 'Ташкент']];
    $byDate = \App\Core\CalendarGrid::groupByDate([$event], 'event_date', 2026, 7, 'event_end_date');
    $html = render_view('app/Views/portal/calendar.php', [
        'type' => $type, 'weeks' => \App\Core\CalendarGrid::build(2026, 7), 'byDate' => $byDate,
        'calLabel' => \App\Core\CalendarGrid::label(2026, 7, 'ru'), 'weekdays' => \App\Core\CalendarGrid::weekdays('ru'),
        'prevMonth' => '2026-06', 'nextMonth' => '2026-08', 'today' => '2026-07-11',
    ]);
    assert_same(3, substr_count($html, 'class="pt-cal__event"'), 'три клетки');
    assert_same(1, substr_count($html, 'class="pt-catcard pt-catcard--event"'), 'в списке месяца — один раз');
    assert_contains('10–12 июля 2026 г.', $html);
    assert_contains('aria-current="date"', $html);
    assert_contains('href="/calendar?m=2026-08"', $html);
    assert_not_contains('public.min.css', $html);
});

function portal_research_type(): array
{
    $f = static fn (string $n, string $l, string $t = 'text'): array => ['name' => $n, 'label' => $l, 'field_type' => $t];

    return [
        'type' => ['id' => 2, 'slug' => 'research', 'name' => 'Исследования и аналитика', 'description' => '', 'root_url' => 0],
        'fields' => [
            $f('authors', 'Авторы'), $f('affiliation', 'Организация'), $f('category', 'Тип материала'),
            $f('doc_date', 'Дата публикации', 'date'), $f('journal', 'Издание'), $f('doc_number', 'Выходные данные'),
            $f('doi', 'DOI'), $f('keywords', 'Ключевые слова'), $f('summary', 'Аннотация', 'textarea'),
            $f('content', 'Текст', 'textarea'), $f('file', 'Полный текст (PDF)', 'file'),
        ],
    ];
}

function portal_research_data(): array
{
    return [
        'authors' => 'Каримов А. Р.; Юсупова Д. Ш.', 'affiliation' => 'ТИТЛП', 'category' => 'Научная статья',
        'doc_date' => '2026-10-14', 'journal' => 'Вестник лёгкой промышленности', 'doc_number' => 'Т. 4, № 3. С. 12–27',
        'doi' => 'https://doi.org/10.5281/zenodo.1000001', 'keywords' => 'хлопок, кластер; экспорт',
        'summary' => 'Сравнение производительности кластеров.', 'file' => '/uploads/public/klastery.pdf',
    ];
}

test('Портал: исследования — тип, авторы и PDF на карточке, фильтр по типу материала', function (): void {
    $_SERVER['REQUEST_URI'] = '/catalog/research';
    $_GET = [];
    $entry = ['id' => 1, 'slug' => 'klastery', 'title' => 'Хлопковые кластеры', 'created_at' => '2026-10-15 10:00:00', 'data' => portal_research_data()];
    $html = render_view('app/Views/portal/catalog.php', portal_research_type() + [
        'entries' => [$entry], 'q' => '', 'sort' => 'new', 'page' => 1, 'pages' => 2, 'total' => 13, 'hasDeadline' => false,
        'kinds' => ['Научная статья', 'Аналитика'], 'kind' => 'Аналитика',
    ]);
    assert_contains('<span class="pt-catcard__kind">Научная статья</span>', $html);
    assert_contains('<p class="pt-catcard__authors">Каримов А. Р., Юсупова Д. Ш.</p>', $html);
    assert_contains('class="pt-catcard__pdf"', $html);
    assert_contains('<dt>Издание</dt>', $html);
    assert_not_contains('<dt>DOI</dt>', $html, 'DOI и ключевые слова — на странице статьи, не в карточке');
    assert_contains('aria-current="page" href="/catalog/research?category=%D0%90%D0%BD%D0%B0%D0%BB%D0%B8%D1%82%D0%B8%D0%BA%D0%B0"', $html, 'выбранный тип подсвечен');
    assert_contains('href="/catalog/research?category=%D0%90%D0%BD%D0%B0%D0%BB%D0%B8%D1%82%D0%B8%D0%BA%D0%B0&amp;page=2"', $html, 'полоса страниц помнит фильтр');
    assert_contains('<input type="hidden" name="category" value="Аналитика">', $html, 'поиск — внутри выбранного типа');

    $html = render_view('app/Views/portal/catalog.php', portal_research_type() + [
        'entries' => [$entry], 'q' => '', 'sort' => 'new', 'page' => 1, 'pages' => 1, 'total' => 1, 'hasDeadline' => false,
        'kinds' => ['Научная статья'], 'kind' => '',
    ]);
    assert_not_contains('pt-cat__kinds', $html, 'фильтр из одного значения не выводится');
});

test('Портал: статья исследования — авторы, ключевые слова, цитата, DOI и Google Scholar', function (): void {
    $_SERVER['REQUEST_URI'] = '/catalog/research/klastery';
    $html = render_view('app/Views/portal/catalog_entry.php', portal_research_type() + [
        'entry' => ['id' => 1, 'slug' => 'klastery', 'title' => 'Хлопковые кластеры', 'created_at' => '2026-10-15 10:00:00', 'data' => portal_research_data()],
    ]);
    assert_contains('<p class="pt-entry__authors">Каримов А. Р., Юсупова Д. Ш. <span>ТИТЛП</span></p>', $html);
    assert_contains('<li>хлопок</li><li>кластер</li><li>экспорт</li>', $html);
    assert_contains('Каримов А. Р., Юсупова Д. Ш. Хлопковые кластеры // Вестник лёгкой промышленности. — 2026. — Т. 4, № 3. С. 12–27. — DOI: 10.5281/zenodo.1000001.', $html);
    assert_contains('<a href="https://doi.org/10.5281/zenodo.1000001" target="_blank" rel="noopener">10.5281/zenodo.1000001</a>', $html);
    assert_contains('О публикации', $html);
    assert_contains('<dt>Издание</dt><dd>Вестник лёгкой промышленности</dd>', $html);
    assert_not_contains('<dt>Авторы</dt>', $html);
    assert_same(2, substr_count($html, '<meta name="citation_author"'));
    assert_contains('<meta name="citation_publication_date" content="2026/10/14">', $html);
    assert_contains('<meta name="citation_doi" content="10.5281/zenodo.1000001">', $html);
    assert_contains('<meta name="citation_pdf_url" content="' . \App\Core\AppUrl::base() . '/uploads/public/klastery.pdf">', $html, 'PDF для Scholar — абсолютным адресом');
    assert_contains('"@type":"ScholarlyArticle"', $html);
    assert_contains('<meta name="description" content="Сравнение производительности кластеров.">', $html, 'описание — из аннотации');
    assert_contains('Полный текст (PDF)', $html);
});

test('Портал: «Размер иконки» пункта меню доходит до шапки (БД)', function (): void {
    ensure_test_db();
    \App\Models\MenuItem::create([
        'lang' => 'ru', 'title' => 'Выставки', 'icon_svg' => 'calendar', 'icon_size' => 26,
        'url_type' => 'custom', 'url_value' => '/expo', 'is_active' => 1, 'sort_order' => 1,
    ]);
    $items = \App\Core\Portal\PortalMenu::items('ru', static fn (): bool => false);
    $expo = array_values(array_filter($items, static fn (array $i): bool => $i['title'] === 'Выставки'))[0] ?? null;
    assert_true($expo !== null);
    assert_same(26, $expo['iconSize']);
    assert_contains('pt-nav__icon--s26', $expo['icon']);
    assert_contains('.pt-nav__icon--s26{--menu-icon-size:26px}', \App\Core\Portal\PortalMenu::sizeCss($items));
    assert_same('', \App\Core\Portal\PortalMenu::sizeCss([['iconSize' => 0, 'children' => []]]), 'без размеров — без правил');
});

test('Портал: пункт меню «Рубрика новостей» ведёт в ленту раздела на языке меню (БД)', function (): void {
    ensure_test_db();
    $slug = 'menu-rubric-' . bin2hex(random_bytes(3));
    \App\Models\NewsCategory::create('Аналитика', $slug);
    $item = ['url_type' => 'news_category', 'url_value' => $slug];
    assert_same('/rubric/' . $slug, \App\Models\MenuItem::resolveUrl($item, 'ru'));
    assert_same('/uz/rubric/' . $slug, \App\Models\MenuItem::resolveUrl($item, 'uz'));
    assert_same('/news', \App\Models\MenuItem::resolveUrl(['url_type' => 'news_category', 'url_value' => 'net-takoy'], 'ru'), 'удалённая рубрика — общая лента, а не 404');

    \App\Models\MenuItem::create([
        'lang' => 'ru', 'title' => 'Аналитика', 'url_type' => 'news_category', 'url_value' => $slug, 'is_active' => 1, 'sort_order' => 1,
    ]);
    $items = \App\Core\Portal\PortalMenu::items('ru', static fn (): bool => false);
    $hit = array_values(array_filter($items, static fn (array $i): bool => $i['url'] === '/rubric/' . $slug));
    assert_same(1, count($hit), 'пункт рубрики попадает в шапку портала');
});

test('Портал: в шапке поиск — одна иконка, подписи языков не уходят в кириллицу (БД)', function (): void {
    ensure_test_db();
    $_SERVER['REQUEST_URI'] = '/catalog/meropriyatiya';
    $_GET = [];
    $html = render_view('app/Views/portal/catalog.php', portal_event_type() + [
        'entries' => [], 'q' => '', 'sort' => 'new', 'page' => 1, 'pages' => 1, 'total' => 0, 'hasDeadline' => false,
    ]);
    assert_same(1, preg_match('#<a class="pt-btn pt-btn--icon pt-btn--search"[^>]*>(.*?)</a>#s', $html, $m));
    assert_same('', trim(strip_tags($m[1])), 'у кнопки поиска нет подписи — только иконка');
    assert_contains('aria-label="Поиск по сайту"', $m[0]);
    if (count(\App\Models\Language::active()) > 1) {
        assert_same(1, preg_match('#<ul class="pt-lang__menu">(.*?)</ul>#s', $html, $m));
        assert_same(0, preg_match('#<a (?![^>]*data-no-translit)[^>]*>#', $m[1]), 'каждая подпись языка — data-no-translit');
        assert_same($m[1], \App\Core\UzCyrillic::html($m[1]), 'на кириллической странице «Eng» остаётся «Eng»');
    }
    assert_same('<a data-no-translit>Eng</a>', \App\Core\UzCyrillic::html('<a data-no-translit>Eng</a>'));
});

test('Записи каталога: порядок по разделу и архив по сроку', function (): void {
    $cards = \App\Core\CatalogCards::class;
    assert_same('upcoming', $cards::resolveOrder('auto', true), 'у мероприятий — предстоящие');
    assert_same('latest', $cards::resolveOrder('auto', false));
    assert_same('latest', $cards::resolveOrder('upcoming', false), 'предстоящих без дат не бывает');
    assert_same('latest', $cards::resolveOrder('чужое', false));

    $events = $cards::layout(portal_event_type()['type'], portal_event_type()['fields']);
    assert_true($events['events'] && !$events['kinds'] && $events['deadline'] === null);
    assert_true($cards::isArchived(['event_date' => '2026-07-10', 'event_end_date' => '2026-07-12'], $events, '2026-07-13'));
    assert_true(!$cards::isArchived(['event_date' => '2026-07-10', 'event_end_date' => '2026-07-12'], $events, '2026-07-12'), 'последний день ещё идёт');
    $jobs = $cards::layout(['slug' => 'vakansii'], [['name' => 'deadline', 'label' => 'Срок', 'field_type' => 'date']]);
    assert_true($cards::isArchived(['deadline' => '2026-07-01'], $jobs, '2026-07-02'));
    $research = $cards::layout(portal_research_type()['type'], portal_research_type()['fields']);
    assert_true($research['research'] && $research['kinds'] && !$research['events']);
});

test('Записи каталога: блок выводит ближайшие мероприятия и исследования по типу (БД)', function (): void {
    ensure_test_db();
    $_SERVER['REQUEST_URI'] = '/';
    $pdo = \App\Core\Database::pdo();
    $day = static fn (int $shift): string => \App\Core\DateFormatter::format(time() + $shift * 86400, 'Y-m-d');
    $events = \App\Models\ContentType::findBySlug('meropriyatiya');
    $research = \App\Models\ContentType::findBySlug('research');
    assert_true($events !== null && $research !== null);
    foreach ([$events, $research] as $t) {
        $pdo->prepare('DELETE FROM content_entries WHERE type_id = :t')->execute([':t' => $t['id']]);
        $pdo->prepare('UPDATE content_types SET is_public = 1 WHERE id = :t')->execute([':t' => $t['id']]);
    }
    $eid = (int) $events['id'];
    \App\Models\ContentEntry::create($eid, 'Прошлая ярмарка', 'ev-past', 'published', ['event_date' => $day(-10), 'event_end_date' => $day(-8)]);
    \App\Models\ContentEntry::create($eid, 'Далёкий форум', 'ev-far', 'published', ['event_date' => $day(30)]);
    \App\Models\ContentEntry::create($eid, 'Выставка идёт', 'ev-now', 'published', ['event_date' => $day(-1), 'event_end_date' => $day(1)]);
    \App\Models\ContentEntry::create($eid, 'Скорая встреча', 'ev-soon', 'published', ['event_date' => $day(3)]);
    \App\Models\ContentEntry::create($eid, 'Черновик события', 'ev-draft', 'draft', ['event_date' => $day(2)]);

    $render = static fn (array $data): string => (string) \App\Core\BlockRenderer::render(['id' => 9101, 'type' => 'catalog_feed', 'data' => json_encode($data), 'custom_css' => ''])['html'];
    $html = $render(['type_id' => $eid, 'limit' => 2]);
    assert_contains('<h2', $html);
    assert_contains('Мероприятия', $html, 'пустой заголовок — название раздела');
    assert_contains('<h3 class="pt-catcard__title">', $html, 'h2 занят шапкой секции');
    assert_true(strpos($html, 'Выставка идёт') !== false && strpos($html, 'Скорая встреча') !== false, 'идущее и ближайшее');
    assert_true(strpos($html, 'Выставка идёт') < strpos($html, 'Скорая встреча'), 'ближайшие первыми');
    assert_not_contains('Прошлая ярмарка', $html);
    assert_not_contains('Далёкий форум', $html, 'сверх «Сколько записей»');
    assert_not_contains('Черновик события', $html);
    assert_contains('href="/catalog/meropriyatiya"', $html, 'ссылка «Все …» — на раздел');
    assert_contains('pt-catfeed--list', $html);

    $latest = $render(['type_id' => $eid, 'limit' => 5, 'order' => 'latest', 'layout' => 'grid', 'columns' => 2, 'all_text' => '']);
    assert_contains('Прошлая ярмарка', $latest, '«Сначала новые» показывает и прошедшие');
    assert_contains('pt-catcard--past', $latest);
    assert_contains('pt-catfeed--grid pt-catfeed--cols-2', $latest);
    assert_not_contains('href="/catalog/meropriyatiya"', $latest, 'без подписи ссылки нет');

    $rid = (int) $research['id'];
    \App\Models\ContentEntry::create($rid, 'Статья о хлопке', 'r-cotton', 'published', portal_research_data());
    \App\Models\ContentEntry::create($rid, 'Обзор рынка', 'r-market', 'published', ['category' => 'Аналитика', 'authors' => 'Иванова Е.']);
    $html = $render(['type_id' => $rid, 'kind' => 'Аналитика', 'title' => 'Аналитика отрасли']);
    assert_contains('Обзор рынка', $html);
    assert_not_contains('Статья о хлопке', $html, 'отбор по «Типу материала»');
    assert_contains('Аналитика отрасли', $html);
    assert_contains('href="/catalog/research"', $html);

    // Закрытый или не выбранный раздел на сайте не выводит ничего, а форма называет причину.
    $pdo->prepare('UPDATE content_types SET is_public = 0 WHERE id = :t')->execute([':t' => $rid]);
    assert_true(\App\Core\BlockRenderer::isVisuallyEmpty($render(['type_id' => $rid])), 'закрытый раздел — пусто');
    assert_true(\App\Core\BlockRenderer::isVisuallyEmpty($render(['type_id' => 0])), 'раздел не выбран — пусто');
    assert_contains('не публичный', implode(' ', \App\Core\BlockHints::forBlock('catalog_feed', ['type_id' => $rid])));
    assert_contains('не выбран', implode(' ', \App\Core\BlockHints::forBlock('catalog_feed', ['type_id' => 0])));
    assert_contains('Дата проведения', implode(' ', \App\Core\BlockHints::forBlock('catalog_feed', ['type_id' => $rid, 'order' => 'upcoming'])));
});
