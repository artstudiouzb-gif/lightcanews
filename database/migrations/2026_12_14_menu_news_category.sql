-- Пункт меню «Рубрика новостей»: ведёт в ленту рубрики или страны
-- (url_value = slug раздела, адрес собирает MenuItem::resolveUrl на языке меню).
ALTER TABLE menu_items
    MODIFY url_type ENUM('page', 'news_index', 'news_category', 'custom') NOT NULL DEFAULT 'custom';
