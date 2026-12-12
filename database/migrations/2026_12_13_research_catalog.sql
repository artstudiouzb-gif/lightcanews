-- «Документы» госсайта становятся разделом «Исследования и аналитика»:
-- научные статьи, аналитические обзоры и исследования отрасли.
-- Адрес /catalog/documenty переезжает на /catalog/research; прежний отвечает
-- 301 (ContentType::LEGACY_SLUGS), пункты меню переводятся на новый адрес.
-- Имена полей с данными сохраняются (doc_date, category, summary, file,
-- doc_number) — меняются подписи, иначе набранное осталось бы без поля.

UPDATE content_types
SET slug = 'research',
    name = 'Исследования и аналитика',
    description = 'Научные статьи, аналитические обзоры и исследования лёгкой промышленности',
    icon = 'microscope'
WHERE slug = 'documenty';

UPDATE content_type_fields f JOIN content_types t ON t.id = f.type_id
SET f.label = CASE f.name
        WHEN 'category'   THEN 'Тип материала'
        WHEN 'doc_date'   THEN 'Дата публикации'
        WHEN 'doc_number' THEN 'Выходные данные'
        WHEN 'summary'    THEN 'Аннотация'
        WHEN 'file'       THEN 'Полный текст (PDF)'
        ELSE f.label END,
    f.required = CASE WHEN f.name = 'file' THEN 0 ELSE f.required END,
    f.sort_order = CASE f.name
        WHEN 'category'   THEN 2
        WHEN 'doc_date'   THEN 3
        WHEN 'doc_number' THEN 5
        WHEN 'summary'    THEN 8
        WHEN 'file'       THEN 11
        ELSE f.sort_order END
WHERE t.slug = 'research';

INSERT INTO content_type_fields (type_id, name, label, field_type, required, sort_order, created_at)
SELECT t.id, f.name, f.label, f.field_type, 0, f.sort_order, NOW()
FROM content_types t
JOIN (
    SELECT 'authors' AS name, 'Авторы' AS label, 'text' AS field_type, 0 AS sort_order
    UNION ALL SELECT 'affiliation',  'Организация',      'text',     1
    UNION ALL SELECT 'journal',      'Издание',          'text',     4
    UNION ALL SELECT 'doi',          'DOI',              'text',     6
    UNION ALL SELECT 'keywords',     'Ключевые слова',   'text',     7
    UNION ALL SELECT 'content',      'Текст',            'textarea', 9
    UNION ALL SELECT 'banner_image', 'Обложка',          'image',    10
) f
WHERE t.slug = 'research'
  AND NOT EXISTS (SELECT 1 FROM content_type_fields x WHERE x.type_id = t.id AND x.name = f.name);

UPDATE menu_items
SET url_value = CONCAT('/catalog/research', SUBSTRING(url_value, CHAR_LENGTH('/catalog/documenty') + 1))
WHERE url_type = 'custom'
  AND (url_value = '/catalog/documenty' OR url_value LIKE '/catalog/documenty/%' OR url_value LIKE '/catalog/documenty?%');
