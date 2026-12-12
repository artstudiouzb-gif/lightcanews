<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Раздел «Исследования и аналитика» — научные статьи, аналитические обзоры и
 * исследования (каталог `research`, бывшие «Документы» госсайта).
 *
 * Знает поля записи и собирает из них то, чего общий шаблон каталога не
 * умеет: строку авторов, ключевые слова, ссылку DOI, библиографическую
 * ссылку «Как цитировать», метатеги Google Scholar (`citation_*`) и
 * ScholarlyArticle. Имена полей с данными унаследованы от «Документов»
 * (`doc_date`, `category`, `summary`, `file`, `doc_number`): переименование
 * оставило бы набранное без поля.
 */
final class Research
{
    public const TYPE = 'research';

    public const AUTHORS = 'authors';
    public const AFFILIATION = 'affiliation';
    public const KIND = 'category';
    public const DATE = 'doc_date';
    public const JOURNAL = 'journal';
    public const ISSUE = 'doc_number';
    public const DOI = 'doi';
    public const KEYWORDS = 'keywords';
    public const ABSTRACT = 'summary';
    public const FILE = 'file';

    /** Поля, которые шаблон показывает своим способом, а не строкой «Сведений». */
    public const OWN_FIELDS = [self::AUTHORS, self::AFFILIATION, self::KEYWORDS, self::DOI];

    /** @param array<string, mixed> $type */
    public static function is(array $type): bool
    {
        return (string) ($type['slug'] ?? '') === self::TYPE;
    }

    /**
     * Авторы по одному. Разделитель — перевод строки или «;»; если их нет —
     * запятая («Иванов И. И., Петров П. П.»). Запятая внутри имени
     * («Smith, J.») требует «;» между авторами.
     *
     * @return list<string>
     */
    public static function authors(mixed $raw): array
    {
        $text = trim(is_scalar($raw) ? (string) $raw : '');
        if ($text === '') {
            return [];
        }
        $pattern = preg_match('/[;\n]/', $text) === 1 ? '/[;\n]+/' : '/,/';

        return self::split($text, $pattern, 30);
    }

    /** @return list<string> */
    public static function keywords(mixed $raw): array
    {
        $text = trim(is_scalar($raw) ? (string) $raw : '');

        return $text === '' ? [] : self::split($text, '/[,;\n]+/', 20);
    }

    /**
     * DOI без префиксов («https://doi.org/», «doi:»). Строка, не похожая на
     * DOI, даёт пустой ответ: ссылка на doi.org с мусором ведёт в никуда.
     */
    public static function doi(mixed $raw): string
    {
        $doi = trim(is_scalar($raw) ? (string) $raw : '');
        $doi = (string) preg_replace('#^(?:https?://(?:dx\.)?doi\.org/|doi:\s*)#i', '', $doi);

        return preg_match('#^10\.\d{4,9}/\S+$#', $doi) === 1 ? $doi : '';
    }

    public static function doiUrl(string $doi): string
    {
        return $doi === '' ? '' : 'https://doi.org/' . $doi;
    }

    /** Дата публикации в виде Y-m-d или пустая строка. */
    public static function date(mixed $raw): string
    {
        $text = trim(is_scalar($raw) ? (string) $raw : '');
        if ($text === '' || strtotime($text) === false) {
            return '';
        }

        return DateFormatter::format($text, 'Y-m-d');
    }

    /**
     * Библиографическая ссылка простым текстом:
     * «Авторы. Название // Издание. — 2026. — Т. 3, № 2. — DOI: 10.…».
     * Без издания вместо него — адрес страницы.
     *
     * @param array<string, mixed> $data
     */
    public static function citation(string $title, array $data, string $url): string
    {
        $authors = self::authors($data[self::AUTHORS] ?? '');
        $journal = trim((string) ($data[self::JOURNAL] ?? ''));
        $issue = trim((string) ($data[self::ISSUE] ?? ''));
        $date = self::date($data[self::DATE] ?? '');
        $doi = self::doi($data[self::DOI] ?? '');

        $head = ($authors !== [] ? rtrim(implode(', ', $authors), '.') . '. ' : '') . rtrim(trim($title), '.');
        $parts = [$journal !== '' ? $head . ' // ' . rtrim($journal, '.') : $head];
        if ($date !== '') {
            $parts[] = substr($date, 0, 4);
        }
        if ($issue !== '') {
            $parts[] = rtrim($issue, '.');
        }
        if ($doi !== '') {
            $parts[] = 'DOI: ' . $doi;
        } elseif ($journal === '' && $url !== '') {
            $parts[] = 'URL: ' . $url;
        }

        return implode('. — ', $parts) . '.';
    }

    /**
     * Метатеги Google Scholar (Highwire Press). Scholar индексирует страницу
     * статьи по ним, а не по Open Graph; PDF ему нужен абсолютным адресом.
     *
     * @param array<string, mixed> $data
     */
    public static function metaTags(string $title, array $data, string $pdfUrl, string $lang): string
    {
        $tags = [['citation_title', $title]];
        foreach (self::authors($data[self::AUTHORS] ?? '') as $author) {
            $tags[] = ['citation_author', $author];
        }
        $date = self::date($data[self::DATE] ?? '');
        if ($date !== '') {
            $tags[] = ['citation_publication_date', str_replace('-', '/', $date)];
        }
        $journal = trim((string) ($data[self::JOURNAL] ?? ''));
        if ($journal !== '') {
            $tags[] = ['citation_journal_title', $journal];
        }
        $doi = self::doi($data[self::DOI] ?? '');
        if ($doi !== '') {
            $tags[] = ['citation_doi', $doi];
        }
        $keywords = self::keywords($data[self::KEYWORDS] ?? '');
        if ($keywords !== []) {
            $tags[] = ['citation_keywords', implode('; ', $keywords)];
        }
        if ($pdfUrl !== '') {
            $tags[] = ['citation_pdf_url', $pdfUrl];
        }
        $tags[] = ['citation_language', $lang];

        $html = '';
        foreach ($tags as [$name, $content]) {
            $html .= '<meta name="' . $name . '" content="' . htmlspecialchars($content, ENT_QUOTES) . '">' . "\n";
        }

        return $html;
    }

    /**
     * ScholarlyArticle для поиска.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function schema(string $title, array $data, string $url, string $image, string $pdfUrl, string $lang): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'ScholarlyArticle',
            'headline' => mb_substr($title, 0, 110),
            'name' => $title,
            'url' => $url,
            'inLanguage' => $lang,
        ];
        $authors = self::authors($data[self::AUTHORS] ?? '');
        if ($authors !== []) {
            $affiliation = trim((string) ($data[self::AFFILIATION] ?? ''));
            $schema['author'] = array_map(static function (string $name) use ($affiliation): array {
                $person = ['@type' => 'Person', 'name' => $name];
                if ($affiliation !== '') {
                    $person['affiliation'] = ['@type' => 'Organization', 'name' => $affiliation];
                }

                return $person;
            }, $authors);
        }
        $date = self::date($data[self::DATE] ?? '');
        if ($date !== '') {
            $schema['datePublished'] = $date;
        }
        $abstract = trim(strip_tags((string) ($data[self::ABSTRACT] ?? '')));
        if ($abstract !== '') {
            $schema['abstract'] = mb_substr($abstract, 0, 2000);
        }
        $keywords = self::keywords($data[self::KEYWORDS] ?? '');
        if ($keywords !== []) {
            $schema['keywords'] = implode(', ', $keywords);
        }
        $kind = trim((string) ($data[self::KIND] ?? ''));
        if ($kind !== '') {
            $schema['genre'] = $kind;
        }
        $journal = trim((string) ($data[self::JOURNAL] ?? ''));
        if ($journal !== '') {
            $schema['isPartOf'] = ['@type' => 'Periodical', 'name' => $journal];
        }
        $doi = self::doi($data[self::DOI] ?? '');
        if ($doi !== '') {
            $schema['sameAs'] = self::doiUrl($doi);
            $schema['identifier'] = ['@type' => 'PropertyValue', 'propertyID' => 'DOI', 'value' => $doi];
        }
        if ($image !== '') {
            $schema['image'] = $image;
        }
        if ($pdfUrl !== '') {
            $schema['encoding'] = ['@type' => 'MediaObject', 'contentUrl' => $pdfUrl, 'encodingFormat' => 'application/pdf'];
        }

        return $schema;
    }

    /** @return list<string> */
    private static function split(string $text, string $pattern, int $limit): array
    {
        $out = [];
        foreach (preg_split($pattern, $text) ?: [] as $part) {
            $part = trim($part, " \t\r\n,;");
            if ($part !== '' && !in_array($part, $out, true)) {
                $out[] = $part;
            }
        }

        return array_slice($out, 0, $limit);
    }
}
