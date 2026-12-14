-- Тип поля каталога «Ссылка» (адрес внешнего сайта) и поле «Сайт мероприятия».
ALTER TABLE content_type_fields
    MODIFY field_type ENUM('text','textarea','number','date','image','file','url','relation') NOT NULL DEFAULT 'text';

INSERT INTO content_type_fields (type_id, name, label, field_type, required, sort_order, created_at)
SELECT t.id, 'website', 'Сайт мероприятия', 'url', 0, 2, NOW()
FROM content_types t
WHERE t.slug = 'meropriyatiya'
  AND NOT EXISTS (SELECT 1 FROM content_type_fields x WHERE x.type_id = t.id AND x.name = 'website');
