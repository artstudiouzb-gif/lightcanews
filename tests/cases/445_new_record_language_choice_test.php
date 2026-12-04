<?php

declare(strict_types=1);

use App\Core\TranslationGroupHelper;

// Панель «Язык и переводы» у новой записи прежде несла скрытое поле с языком
// по умолчанию и ничего не предлагала: новость и страница всегда получали
// основной язык, что бы ни выбрал редактор.
test('Новая запись: язык выбирается в панели «Язык и переводы»', function (): void {
    ensure_test_db();
    $saved = $_GET;
    try {
        $_GET['lang'] = 'uz';
        $html = TranslationGroupHelper::renderSidebarMetaBox('news', []);
        assert_contains('type="radio" name="lang" value="uz" checked', $html, 'язык из адреса выбран');
        assert_contains('type="radio" name="lang" value="ru"', $html, 'другой язык можно выбрать');
        assert_not_contains('type="hidden" name="lang"', $html, 'скрытое поле не перебивает выбор');

        unset($_GET['lang']);
        $edit = TranslationGroupHelper::renderSidebarMetaBox('news', ['id' => 999999, 'lang' => 'uz']);
        assert_contains('type="hidden" name="lang" value="uz"', $edit, 'у сохранённой записи язык прежний');
        assert_not_contains('type="radio"', $edit, 'у сохранённой записи выбора в панели нет');
    } finally {
        $_GET = $saved;
    }
});
