-- Мероприятия: необязательная «Дата окончания» — срок «с … по …».
-- Пустая дата окончания означает однодневное мероприятие (App\Core\EventDates).
INSERT INTO content_type_fields (type_id, name, label, field_type, required, sort_order, created_at)
SELECT t.id, 'event_end_date', 'Дата окончания', 'date', 0, 0, NOW()
FROM content_types t
WHERE t.slug = 'meropriyatiya'
  AND NOT EXISTS (SELECT 1 FROM content_type_fields x WHERE x.type_id = t.id AND x.name = 'event_end_date');
