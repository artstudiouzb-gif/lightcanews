<?php

declare(strict_types=1);

use App\Core\ContentFields;
use App\Models\ContentEntry;
use App\Models\ContentType;

// --- Юнит: рендер значения поля для фронтенда (без БД, кроме relation) ---

test('ContentFields::displayValue безопасно рендерит по типу поля', function () {
    $text = ContentFields::displayValue(['label' => 'Имя', 'field_type' => 'text', 'options' => []], '<b>x</b>');
    assert_same('&lt;b&gt;x&lt;/b&gt;', $text);

    $area = ContentFields::displayValue(['label' => 'Опис', 'field_type' => 'textarea', 'options' => []], "a\nb");
    assert_contains('<br', $area);

    $date = ContentFields::displayValue(['label' => 'Дата', 'field_type' => 'date', 'options' => []], '2026-03-15');
    assert_same('15.03.2026', $date);

    $img = ContentFields::displayValue(['label' => 'Фото', 'field_type' => 'image', 'options' => []], '/uploads/public/a.png');
    assert_contains('<img src="/uploads/public/a.png"', $img);
    assert_contains('loading="lazy"', $img);

    $file = ContentFields::displayValue(['label' => 'Документ', 'field_type' => 'file', 'options' => []], '/uploads/public/d.pdf');
    assert_contains('href="/uploads/public/d.pdf"', $file);
    assert_contains('download', $file);

    // Пустые значения дают пустую строку.
    assert_same('', ContentFields::displayValue(['label' => 'x', 'field_type' => 'text', 'options' => []], ''));
    assert_same('', ContentFields::displayValue(['label' => 'x', 'field_type' => 'text', 'options' => []], null));
});

test('ContentType::allPublic содержит стартовые госразделы, скрытые исключены (БД)', function () {
    ensure_test_db();
    $slugs = array_map(static fn ($t) => $t['slug'], ContentType::allPublic());
    foreach (['research', 'vakansii', 'tendery'] as $slug) {
        assert_true(in_array($slug, $slugs, true), "публичный тип {$slug} присутствует");
    }

    // Скрытый тип не попадает в allPublic.
    $hidden = 'hidden-' . bin2hex(random_bytes(3));
    $id = ContentType::create($hidden, 'Скрытый', false, 'нет', false);
    $slugs2 = array_map(static fn ($t) => $t['slug'], ContentType::allPublic());
    assert_false(in_array($hidden, $slugs2, true), 'скрытый тип исключён из allPublic');
    ContentType::delete($id);
});

test('ContentEntry::forTypePublic — пагинация, поиск и сортировка (БД)', function () {
    ensure_test_db();
    $pdo = \App\Core\Database::pdo();
    $type = ContentType::findBySlug('research');
    $tid = (int) $type['id'];
    $pdo->prepare('DELETE FROM content_entries WHERE type_id = :t')->execute([':t' => $tid]);

    for ($i = 1; $i <= 15; $i++) {
        ContentEntry::create($tid, 'Документ ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'doc-' . $i, 'published', [
            'category' => $i % 2 ? 'Приказы' : 'Постановления',
        ]);
    }
    // Черновик не должен считаться.
    ContentEntry::create($tid, 'Черновик', 'doc-draft', 'draft', []);

    assert_same(15, ContentEntry::countTypePublic($tid));
    assert_same(12, count(ContentEntry::forTypePublic($tid, '', 'new', 12, 0)));
    assert_same(3, count(ContentEntry::forTypePublic($tid, '', 'new', 12, 12)));
    assert_same(7, ContentEntry::countTypePublic($tid, 'Постановления'));

    $byTitle = ContentEntry::forTypePublic($tid, '', 'title', 1, 0);
    assert_same('Документ 01', $byTitle[0]['title']);

    $pdo->prepare('DELETE FROM content_entries WHERE type_id = :t')->execute([':t' => $tid]);
});

test('Стартовые госразделы имеют ожидаемые поля (БД)', function () {
    ensure_test_db();
    $doc = ContentType::findBySlug('research');
    assert_true($doc !== null, 'тип «Исследования и аналитика» существует');
    assert_same(null, ContentType::findBySlug('documenty'), 'прежний slug «Документов» занят быть не должен — по нему идёт 301');
    $names = array_map(static fn ($f) => $f['name'], ContentType::fields((int) $doc['id']));
    foreach (['authors', 'affiliation', 'category', 'doc_date', 'journal', 'doc_number', 'doi', 'keywords', 'summary', 'content', 'banner_image', 'file'] as $n) {
        assert_true(in_array($n, $names, true), "поле {$n} присутствует");
    }
});

test('Research: авторы, ключевые слова и DOI разбираются как в редакции', function () {
    $r = \App\Core\Research::class;
    assert_same(['Иванов И. И.', 'Петров П. П.'], $r::authors('Иванов И. И., Петров П. П.'));
    assert_same(['Smith, J.', 'Doe, A.'], $r::authors("Smith, J.;\n Doe, A."), 'с «;» запятая — часть имени');
    assert_same([], $r::authors(''));
    assert_same(['хлопок', 'пряжа'], $r::keywords('хлопок, пряжа; хлопок'));
    assert_same('10.1000/xyz-1', $r::doi('https://doi.org/10.1000/xyz-1'));
    assert_same('10.1000/xyz-1', $r::doi('doi: 10.1000/xyz-1'));
    assert_same('', $r::doi('javascript:alert(1)'), 'не DOI — не ссылка');
    assert_same(
        'Аналитический отдел. Рынок пряжи. — 2026. — URL: https://x.uz/r.',
        $r::citation('Рынок пряжи', ['authors' => 'Аналитический отдел', 'doc_date' => '2026-10-02'], 'https://x.uz/r'),
        'без издания — адрес страницы'
    );
});

test('ContentEntry: фильтр списка по значению поля и набор значений (БД)', function () {
    ensure_test_db();
    $tid = (int) ContentType::findBySlug('research')['id'];
    \App\Core\Database::pdo()->prepare('DELETE FROM content_entries WHERE type_id = :t')->execute([':t' => $tid]);
    ContentEntry::create($tid, 'Статья 1', 'r-1', 'published', ['category' => 'Научная статья']);
    ContentEntry::create($tid, 'Статья 2', 'r-2', 'published', ['category' => 'Научная статья']);
    ContentEntry::create($tid, 'Обзор', 'r-3', 'published', ['category' => 'Аналитика']);
    ContentEntry::create($tid, 'Черновик', 'r-4', 'draft', ['category' => 'Черновики']);

    assert_same(['Научная статья', 'Аналитика'], ContentEntry::publicFieldValues($tid, 'category'), 'частые первыми, черновик не в счёт');
    assert_same(1, ContentEntry::countTypePublic($tid, '', null, ['category' => 'Аналитика']));
    $rows = ContentEntry::forTypePublic($tid, '', 'new', 12, 0, null, ['category' => 'Научная статья']);
    assert_same(2, count($rows));
    assert_same([], ContentEntry::publicFieldValues($tid, "category') OR 1=1 -- "), 'имя поля — только [a-z0-9_]');

    // На языке перевода значения — из перевода: фильтр предлагает то, что видно на странице.
    $id = (int) ContentEntry::findPublishedBySlug($tid, 'r-3')['id'];
    ContentEntry::upsertTranslation($id, 'uz', 'Sharh', ['category' => 'Tahlil']);
    assert_same(['Tahlil'], ContentEntry::publicFieldValues($tid, 'category', 'uz'));
    assert_same(1, ContentEntry::countTypePublic($tid, '', 'uz', ['category' => 'Tahlil']));
    assert_same(0, ContentEntry::countTypePublic($tid, '', 'uz', ['category' => 'Аналитика']));
});
