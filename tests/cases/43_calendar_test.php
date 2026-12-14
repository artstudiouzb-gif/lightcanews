<?php

declare(strict_types=1);

use App\Core\CalendarGrid;

test('CalendarGrid::build: июль 2026 начинается со среды, 5 недель, все дни на месте', function () {
    $weeks = CalendarGrid::build(2026, 7);
    assert_same(5, count($weeks));
    // 1 июля 2026 — среда: Пн и Вт пустые.
    assert_same(null, $weeks[0][0]['day']);
    assert_same(null, $weeks[0][1]['day']);
    assert_same(1, $weeks[0][2]['day']);
    assert_same('2026-07-01', $weeks[0][2]['date']);
    // Последний день месяца присутствует.
    $days = [];
    foreach ($weeks as $week) {
        foreach ($week as $cell) {
            if ($cell['day'] !== null) {
                $days[] = $cell['day'];
            }
        }
    }
    assert_same(31, count($days));
    assert_same(31, max($days));
    // Каждая неделя — ровно 7 ячеек.
    foreach ($weeks as $week) {
        assert_same(7, count($week));
    }
});

test('CalendarGrid: parseMonth, label и переходы между месяцами', function () {
    assert_same([2026, 7], CalendarGrid::parseMonth('2026-07'));
    assert_same([(int) date('Y'), (int) date('n')], CalendarGrid::parseMonth('мусор'));
    assert_same([(int) date('Y'), (int) date('n')], CalendarGrid::parseMonth('2026-13'));

    assert_same('Июль 2026', CalendarGrid::label(2026, 7));
    assert_same('Iyul 2026', CalendarGrid::label(2026, 7, 'uz'));
    assert_same('July 2026', CalendarGrid::label(2026, 7, 'en'));
    assert_same(['Du', 'Se', 'Ch', 'Pa', 'Ju', 'Sh', 'Ya'], CalendarGrid::weekdays('uz'));
    assert_same('2026-06', CalendarGrid::shiftMonth(2026, 7, -1));
    assert_same('2026-08', CalendarGrid::shiftMonth(2026, 7, 1));
    // Через границу года.
    assert_same('2025-12', CalendarGrid::shiftMonth(2026, 1, -1));
    assert_same('2027-01', CalendarGrid::shiftMonth(2026, 12, 1));
});

test('CalendarGrid::groupByDate: фильтрует месяц, сортирует, декодирует JSON', function () {
    $entries = [
        ['title' => 'B', 'data' => json_encode(['event_date' => '2026-07-15'])],
        ['title' => 'A', 'data' => json_encode(['event_date' => '2026-07-03', 'location' => 'Зал 1'])],
        ['title' => 'Другой месяц', 'data' => json_encode(['event_date' => '2026-08-01'])],
        ['title' => 'Без даты', 'data' => json_encode(['location' => 'X'])],
        ['title' => 'Мусорная дата', 'data' => json_encode(['event_date' => '15.07.2026'])],
    ];

    $grouped = CalendarGrid::groupByDate($entries, 'event_date', 2026, 7);
    assert_same(['2026-07-03', '2026-07-15'], array_keys($grouped));
    assert_same('A', (string) $grouped['2026-07-03'][0]['title']);
    assert_same('Зал 1', (string) $grouped['2026-07-03'][0]['data']['location'], 'JSON декодирован');
});

test('Календарь: тип «Мероприятия» засеян с полем event_date (БД)', function () {
    ensure_test_db();
    \App\Core\Database::pdo()->exec((string) file_get_contents(__DIR__ . '/../../database/migrations/2026_07_08_events_calendar.sql'));

    $type = \App\Models\ContentType::findBySlug('meropriyatiya');
    assert_true($type !== null, 'тип существует');
    assert_same(1, (int) $type['is_public']);

    $fields = array_column(\App\Models\ContentType::fields((int) $type['id']), 'name');
    assert_true(in_array('event_date', $fields, true), 'поле даты на месте');
});

test('EventDates::range: конец раньше начала, пустой или мусор — один день', function () {
    $r = static fn (array $d) => \App\Core\EventDates::range($d);
    assert_same(['2026-09-12', '2026-09-14'], $r(['event_date' => '2026-09-12', 'event_end_date' => '2026-09-14']));
    assert_same(['2026-09-12', '2026-09-12'], $r(['event_date' => '2026-09-12']));
    assert_same(['2026-09-12', '2026-09-12'], $r(['event_date' => '2026-09-12', 'event_end_date' => '2026-09-10']), 'конец раньше начала');
    assert_same(['2026-09-12', '2026-09-12'], $r(['event_date' => '2026-09-12', 'event_end_date' => '2026-02-31']), 'несуществующая дата');
    assert_same(null, $r(['event_end_date' => '2026-09-14']), 'без начала срока нет');
    // Срок ограничен: календарь раскладывает его по дням.
    $long = $r(['event_date' => '2026-01-01', 'event_end_date' => '2099-01-01']);
    assert_same('2027-01-01', $long[1] ?? '', '366 дней от начала');
});

test('EventDates::label: срок словами на трёх языках', function () {
    $l = [\App\Core\EventDates::class, 'label'];
    assert_same('12–14 сентября 2026 г.', $l('2026-09-12', '2026-09-14'));
    assert_same('30 сентября – 2 октября 2026 г.', $l('2026-09-30', '2026-10-02'));
    assert_same('28 декабря 2026 г. – 3 января 2027 г.', $l('2026-12-28', '2027-01-03'));
    assert_same('12 сентября 2026 г.', $l('2026-09-12', '2026-09-12'));
    assert_same('September 12–14, 2026', $l('2026-09-12', '2026-09-14', 'en'));
    assert_same('September 30 – October 2, 2026', $l('2026-09-30', '2026-10-02', 'en'));
    assert_same('12–14-sentabr, 2026-yil', $l('2026-09-12', '2026-09-14', 'uz'));
});

test('EventDates::isPast: прошедшим считается после последнего дня', function () {
    $d = ['event_date' => '2026-09-12', 'event_end_date' => '2026-09-14'];
    assert_true(!\App\Core\EventDates::isPast($d, '2026-09-14'), 'в последний день ещё идёт');
    assert_true(\App\Core\EventDates::isPast($d, '2026-09-15'));
    assert_true(\App\Core\EventDates::isPast(['event_date' => '2026-09-12'], '2026-09-13'));
    assert_true(!\App\Core\EventDates::isPast(['location' => 'X'], '2026-09-13'), 'без даты — не архив');
});

test('CalendarGrid::groupByDate: многодневное мероприятие стоит в каждом своём дне месяца', function () {
    $entries = [
        ['id' => 1, 'title' => 'Выставка', 'data' => json_encode(['event_date' => '2026-06-29', 'event_end_date' => '2026-07-02'])],
        ['id' => 2, 'title' => 'Форум', 'data' => json_encode(['event_date' => '2026-07-02', 'event_end_date' => '2026-07-01'])],
    ];
    $grouped = CalendarGrid::groupByDate($entries, 'event_date', 2026, 7, 'event_end_date');
    assert_same(['2026-07-01', '2026-07-02'], array_keys($grouped), 'дни июня не попадают, конец раньше начала — один день');
    assert_same(['Выставка', 'Форум'], array_column($grouped['2026-07-02'], 'title'));
    // Без поля окончания — прежнее поведение: только день начала.
    assert_same(['2026-07-02'], array_keys(CalendarGrid::groupByDate($entries, 'event_date', 2026, 7)));
});

test('Каталог: у многодневного мероприятия срок словами, без отдельной даты окончания', function () {
    $entries = [['id' => 7, 'slug' => 'vystavka', 'title' => 'Выставка «Текстиль»', 'data' => ['event_date' => '2026-07-10', 'event_end_date' => '2026-07-12']]];
    $_GET = [];
    $html = render_view('app/Views/site/_catalog_list.php', [
        'type' => ['slug' => 'meropriyatiya', 'name' => 'Мероприятия', 'root_url' => 0],
        'fields' => [
            ['name' => 'event_date', 'label' => 'Дата проведения', 'field_type' => 'date'],
            ['name' => 'event_end_date', 'label' => 'Дата окончания', 'field_type' => 'date'],
        ],
        'entries' => [$entries[0] + ['created_at' => '2026-06-01 10:00:00', 'is_archived' => false]],
        'q' => '', 'sort' => 'new', 'page' => 1, 'pages' => 1, 'total' => 1, 'hasDeadline' => false,
    ]);
    assert_contains('10–12 июля 2026 г.', $html, 'срок словами в карточке');
    assert_true(!str_contains($html, 'Дата окончания'), 'дата окончания не дублируется отдельной строкой');

    $grouped = CalendarGrid::groupByDate($entries, 'event_date', 2026, 7, 'event_end_date');
    assert_same(3, count($grouped), 'три клетки');
});

test('SchemaOrg::event: endDate у многодневного мероприятия', function () {
    $data = \App\Core\SchemaOrg::event('Форум', 'https://example.test/x', '2026-09-12T10:00', '', '', '', '2026-09-14');
    assert_same('2026-09-14', $data['endDate'] ?? null);
    assert_true(!isset(\App\Core\SchemaOrg::event('Форум', 'https://example.test/x', '2026-09-12')['endDate']));
});

test('Календарь: миграция добавляет «Дату окончания» и не дублирует её (БД)', function () {
    ensure_test_db();
    $pdo = \App\Core\Database::pdo();
    $pdo->exec((string) file_get_contents(__DIR__ . '/../../database/migrations/2026_07_08_events_calendar.sql'));
    $sql = (string) file_get_contents(__DIR__ . '/../../database/migrations/2026_12_12_event_end_date.sql');
    $pdo->exec($sql);
    $pdo->exec($sql);

    $type = \App\Models\ContentType::findBySlug('meropriyatiya');
    $fields = \App\Models\ContentType::fields((int) ($type['id'] ?? 0));
    $names = array_column($fields, 'name');
    assert_same(1, count(array_keys($names, 'event_end_date', true)), 'поле одно');
    assert_same(['event_date', 'event_end_date'], array_slice($names, 0, 2), 'сразу после даты начала');
    $end = array_values(array_filter($fields, static fn ($f) => $f['name'] === 'event_end_date'))[0];
    assert_same('date', (string) $end['field_type']);
    assert_same(0, (int) $end['required']);
});

test('Поле «Ссылка»: адрес без схемы получает https, чужая схема отбрасывается, на странице — ссылка', function () {
    $f = ['name' => 'website', 'label' => 'Сайт мероприятия', 'field_type' => 'url'];
    assert_same('https://expo.uz', \App\Core\ContentFields::normalizeUrl('expo.uz'));
    assert_same('http://www.expo.uz/ru/', \App\Core\ContentFields::normalizeUrl(' http://www.expo.uz/ru/ '));
    assert_same(null, \App\Core\ContentFields::normalizeUrl('javascript:alert(1)'));
    assert_same(null, \App\Core\ContentFields::normalizeUrl('не адрес'));
    assert_same('', \App\Core\ContentFields::displayValue($f, 'javascript:alert(1)'));
    $html = \App\Core\ContentFields::displayValue($f, 'https://www.expo.uz/ru/');
    assert_contains('href="https://www.expo.uz/ru/"', $html);
    assert_contains('>expo.uz/ru</a>', $html);
    assert_contains('type="url"', \App\Core\ContentFields::renderInput($f, ''));
    assert_true(in_array('url', \App\Models\ContentType::FIELD_TYPES, true));

    $_POST = ['f_website' => 'javascript:alert(1)'];
    [, $errors] = \App\Core\ContentFields::collect([$f]);
    assert_true(isset($errors['website']), 'чужая схема не сохраняется');
    $_POST = ['f_website' => 'expo.uz'];
    [$values] = \App\Core\ContentFields::collect([$f]);
    assert_same('https://expo.uz', $values['website']);
    $_POST = [];
});
