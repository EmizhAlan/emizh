<?php

declare(strict_types=1);

namespace Emizh\Classes;

/**
 * Проверка ссылок и картинок в markdown.
 *
 * Сеть не используется: внешние адреса считаются корректными, проверяются
 * только внутренние ссылки на страницы (?page=slug), файлы в data/uploads
 * и безопасность схемы. Нужна для предупреждений в предпросмотре.
 */
final class LinkChecker
{
    /** Больше предупреждений всё равно никто не прочитает */
    private const MAX_ISSUES = 30;

    /** Разрешённые схемы внешних ссылок */
    private const SAFE_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * Найти проблемы со ссылками и картинками.
     *
     * @param list<string> $knownSlugs Существующие слаги страниц
     * @return list<array{line:int, message:string, url:string}>
     */
    public function check(string $markdown, array $knownSlugs): array
    {
        $issues = [];
        $inCode = false;

        foreach (explode("\n", $markdown) as $index => $line) {
            $lineNumber = $index + 1;

            // Внутри блока кода ссылки не разбираются
            if (preg_match('/^\s*```/', $line) === 1) {
                $inCode = !$inCode;
                continue;
            }

            if ($inCode || trim($line) === '') {
                continue;
            }

            // Картинки: ![alt](url)
            if (preg_match_all('/!\[[^\]]*\]\(([^)]*)\)/', $line, $images, PREG_SET_ORDER) > 0) {
                foreach ($images as $image) {
                    $url = trim($image[1]);
                    $message = $this->checkImage($url);
                    if ($message !== null) {
                        $issues[] = ['line' => $lineNumber, 'message' => $message, 'url' => $url];
                    }
                }
            }

            // Ссылки: [текст](url). Картинки убираем, чтобы не проверять дважды
            $withoutImages = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $line) ?? '';

            if (preg_match_all('/\[[^\]]*\]\(([^)]*)\)/', $withoutImages, $links, PREG_SET_ORDER) > 0) {
                foreach ($links as $link) {
                    $url = trim($link[1]);
                    $message = $this->checkLink($url, $knownSlugs);
                    if ($message !== null) {
                        $issues[] = ['line' => $lineNumber, 'message' => $message, 'url' => $url];
                    }
                }
            }

            if (count($issues) >= self::MAX_ISSUES) {
                break;
            }
        }

        return $issues;
    }

    /**
     * HTML-блок предупреждений. Пустая строка, если проблем нет.
     *
     * @param list<array{line:int, message:string, url:string}> $issues
     */
    public static function toHtml(array $issues): string
    {
        if ($issues === []) {
            return '';
        }

        $count = count($issues);
        $title = 'В тексте ' . $count . ' ' . self::plural($count, 'проблема', 'проблемы', 'проблем')
            . ' со ссылками';

        $items = '';
        foreach ($issues as $issue) {
            $line = (int)($issue['line'] ?? 0);
            $message = (string)($issue['message'] ?? '');
            $url = (string)($issue['url'] ?? '');

            $items .= '<li>'
                . '<span class="preview-warnings-line">стр. ' . $line . '</span> '
                . self::escape($message);
            if ($url !== '') {
                $items .= ' <code>' . self::escape($url) . '</code>';
            }
            $items .= '</li>';
        }

        return '<div class="preview-warnings" role="status">'
            . '<p class="preview-warnings-title">' . self::escape($title) . '</p>'
            . '<ul class="preview-warnings-list">' . $items . '</ul>'
            . '</div>';
    }

    /**
     * Проверить картинку. Возвращает текст проблемы или null.
     */
    private function checkImage(string $url): ?string
    {
        if ($url === '') {
            return 'Пустая ссылка на картинку';
        }

        // Внешние картинки проверить нельзя — считаем корректными
        if ($this->scheme($url) !== null) {
            return null;
        }

        if (str_starts_with($url, 'uploads/')) {
            $file = basename($url);
            if ($file === '' || !Storage::fileExists('uploads/' . $file)) {
                return 'Картинка не найдена: data/uploads/' . $file;
            }
        }

        return null;
    }

    /**
     * Проверить ссылку. Возвращает текст проблемы или null.
     *
     * @param list<string> $knownSlugs
     */
    private function checkLink(string $url, array $knownSlugs): ?string
    {
        if ($url === '') {
            return 'Пустая ссылка';
        }

        // Якорь внутри страницы
        if (str_starts_with($url, '#')) {
            return null;
        }

        $scheme = $this->scheme($url);
        if ($scheme !== null) {
            if (in_array($scheme, self::SAFE_SCHEMES, true)) {
                return null;
            }
            return 'Схема «' . $scheme . '» не поддерживается — ссылка будет неактивна';
        }

        // Внутренняя ссылка на страницу: ?page=slug, index.php?page=slug
        if (preg_match('/(?:\?|&)page=([^&#]+)/', $url, $m) === 1) {
            $slug = urldecode($m[1]);
            if (!in_array($slug, $knownSlugs, true)) {
                return 'Страница «' . $slug . '» не найдена';
            }
            return null;
        }

        // Голый слаг: [текст](about)
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $url) === 1) {
            if (!in_array($url, $knownSlugs, true)) {
                return 'Страница «' . $url . '» не найдена — возможно, имелось в виду ?page=' . $url;
            }
        }

        return null;
    }

    /**
     * Схема URL (http, mailto, …) или null для относительной ссылки.
     */
    private function scheme(string $url): ?string
    {
        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.\-]*):/', $url, $m) === 1) {
            return strtolower($m[1]);
        }

        return null;
    }

    /**
     * Склонение существительного по числу: 1 проблема, 2 проблемы, 5 проблем.
     */
    private static function plural(int $count, string $one, string $few, string $many): string
    {
        $mod10 = $count % 10;
        $mod100 = $count % 100;

        if ($mod10 === 1 && $mod100 !== 11) {
            return $one;
        }

        if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
            return $few;
        }

        return $many;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
