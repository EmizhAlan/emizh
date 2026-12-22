<?php

declare(strict_types=1);

namespace Emizh\Classes;

use InvalidArgumentException;
use Throwable;

/**
 * Модель сайта: настройки + список страниц + порядок.
 *
 * Читает и пишет data/site.json.
 */
final class Site
{
    /** Доступные темы оформления: ключ => подпись для интерфейса. */
    private const THEMES = [
        'auto'  => 'Системная',
        'light' => 'Светлая',
        'dark'  => 'Тёмная',
    ];

    /** Системные пресеты шрифтов: ключ => подпись для интерфейса. */
    private const FONTS = [
        'system-ui' => 'Системный',
        'sans'      => 'Гротеск (Arial)',
        'serif'     => 'С серифами (Georgia)',
        'mono'      => 'Моноширинный',
    ];

    /**
     * Пресеты шрифтов Google Fonts: ключ => подпись и параметр family
     * для css2-запроса. Подключаются только когда выбран один из них.
     */
    private const GOOGLE_FONTS = [
        'inter'         => ['label' => 'Inter', 'family' => 'Inter:wght@400;600;700'],
        'roboto'        => ['label' => 'Roboto', 'family' => 'Roboto:wght@400;500;700'],
        'montserrat'    => ['label' => 'Montserrat', 'family' => 'Montserrat:wght@400;600;700'],
        'lora'          => ['label' => 'Lora', 'family' => 'Lora:wght@400;600'],
        'jetbrains-mono' => ['label' => 'JetBrains Mono', 'family' => 'JetBrains+Mono:wght@400;600'],
    ];

    /** Базовый адрес таблиц стилей Google Fonts. */
    private const GOOGLE_FONTS_BASE = 'https://fonts.googleapis.com/css2';

    /** CSS-стеки шрифтов для каждого пресета. */
    private const FONT_STACKS = [
        'system-ui' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
        'sans'      => 'Helvetica, Arial, "Segoe UI", Roboto, sans-serif',
        'serif'     => 'Georgia, "Times New Roman", "PT Serif", serif',
        'mono'      => '"SF Mono", SFMono-Regular, Consolas, "Liberation Mono", Menlo, monospace',
        'inter'         => '"Inter", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
        'roboto'        => '"Roboto", system-ui, -apple-system, "Segoe UI", Arial, sans-serif',
        'montserrat'    => '"Montserrat", system-ui, -apple-system, "Segoe UI", Arial, sans-serif',
        'lora'          => '"Lora", Georgia, "Times New Roman", "PT Serif", serif',
        'jetbrains-mono' => '"JetBrains Mono", "SF Mono", SFMono-Regular, Consolas, "Liberation Mono", Menlo, monospace',
    ];

    /** Акцентный цвет по умолчанию. */
    private const DEFAULT_ACCENT = '#3b82f6';

    /** Пресеты цветовых схем: ключ => подпись и акцентный цвет. */
    private const COLOR_PRESETS = [
        'blue'    => ['label' => 'Синяя', 'accent' => '#3b82f6'],
        'emerald' => ['label' => 'Изумрудная', 'accent' => '#10b981'],
        'violet'  => ['label' => 'Фиолетовая', 'accent' => '#8b5cf6'],
    ];

    private string $title;
    private string $accentColor;
    private string $font;
    private string $theme;
    private string $description;
    private string $author;
    private string $homePage;
    /** @var string[] */
    private array $pageOrder;
    private string $logo;
    private string $favicon = '';
    /** Путь к .ico, сгенерированному из favicon (PNG). */
    private string $faviconIco = '';
    /** Пользовательские CSS-стили для вставки в <head>. */
    private string $customCss = '';
    private bool $showLogoInHeader = true;

    /** Максимальный размер пользовательских CSS-стилей, символов. */
    public const CUSTOM_CSS_MAX_LENGTH = 20000;

    public function __construct(
        string $title = 'Мой сайт',
        string $accentColor = self::DEFAULT_ACCENT,
        string $font = 'system-ui',
        string $theme = 'auto',
        string $description = '',
        string $author = '',
        string $homePage = '',
        array $pageOrder = [],
        string $logo = '',
        string $favicon = '',
        string $faviconIco = '',
        string $customCss = '',
        bool $showLogoInHeader = true
    ) {
        $this->title = trim($title) !== '' ? trim($title) : 'Мой сайт';
        $this->accentColor = self::normalizeColor($accentColor);
        $this->font = self::normalizeFont($font);
        $this->theme = self::normalizeTheme($theme);
        $this->description = $description;
        $this->author = $author;
        $this->homePage = $homePage;
        $this->pageOrder = array_values(array_unique($pageOrder));
        $this->logo = $logo;
        $this->favicon = $favicon;
        $this->faviconIco = $faviconIco;
        $this->customCss = self::normalizeCustomCss($customCss);
        $this->showLogoInHeader = $showLogoInHeader;
    }

    /**
     * Загрузить сайт из data/site.json.
     * Если файла нет — создаётся с дефолтными настройками.
     */
    public static function load(): self
    {
        Storage::ensureData();

        if (!Storage::fileExists('site.json')) {
            $site = new self();
            $site->save();
            return $site;
        }

        $data = Storage::readJson('site.json');

        return new self(
            (string) ($data['title'] ?? 'Мой сайт'),
            (string) ($data['accentColor'] ?? self::DEFAULT_ACCENT),
            (string) ($data['font'] ?? 'system-ui'),
            (string) ($data['theme'] ?? 'auto'),
            (string) ($data['description'] ?? ''),
            (string) ($data['author'] ?? ''),
            (string) ($data['homePage'] ?? ''),
            is_array($data['pageOrder'] ?? null) ? $data['pageOrder'] : [],
            (string) ($data['logo'] ?? ''),
            (string)($data['favicon'] ?? ''),
            (string) ($data['faviconIco'] ?? ''),
            (string) ($data['customCss'] ?? ''),
            (bool) ($data['showLogoInHeader'] ?? true)
        );
    }

    /**
     * Безопасная загрузка для читательской части.
     *
     * Если site.json повреждён — пишет ошибку в лог и возвращает сайт
     * с дефолтными настройками, чтобы посетитель увидел контент, а не ошибку.
     * Ничего не сохраняет, поэтому не может перезаписать данные.
     *
     * В админке этот метод применять не следует: там сохранение настроек
     * поверх дефолта привело бы к потере реальных настроек владельца.
     */
    public static function loadSafe(): self
    {
        try {
            return self::load();
        } catch (Throwable $e) {
            Storage::log('site.json повреждён, показываем дефолтные настройки: ' . $e->getMessage());
            return new self();
        }
    }

    /**
     * Сохранить настройки сайта в data/site.json.
     */
    public function save(): void
    {
        Storage::writeJson('site.json', $this->toArray());
    }

    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'accentColor' => $this->accentColor,
            'font' => $this->font,
            'theme' => $this->theme,
            'description' => $this->description,
            'author' => $this->author,
            'homePage' => $this->homePage,
            'pageOrder' => $this->pageOrder,
            'logo' => $this->logo,
            'favicon' => $this->favicon,
            'faviconIco' => $this->faviconIco,
            'customCss' => $this->customCss,
            'showLogoInHeader' => $this->showLogoInHeader,
        ];
    }

    // ---------- Геттеры ----------

    public function title(): string { return $this->title; }
    public function accentColor(): string { return $this->accentColor; }
    public function font(): string { return $this->font; }
    public function theme(): string { return $this->theme; }
    public function description(): string { return $this->description; }
    public function author(): string { return $this->author; }
    public function homePage(): string { return $this->homePage; }

    /** @return string[] */
    public function pageOrder(): array { return $this->pageOrder; }

    public function logo(): string { return $this->logo; }
    public function favicon(): string { return $this->favicon; }
    public function faviconIco(): string { return $this->faviconIco; }
    public function customCss(): string { return $this->customCss; }

    public function showLogoInHeader(): bool { return $this->showLogoInHeader; }

    // ---------- Пресеты и производные значения ----------

    /**
     * Доступные темы оформления: ключ => подпись.
     * @return array<string, string>
     */
    public static function themes(): array
    {
        return self::THEMES;
    }

    /**
     * Системные пресеты шрифтов: ключ => подпись.
     * @return array<string, string>
     */
    public static function systemFonts(): array
    {
        return self::FONTS;
    }

    /**
     * Пресеты шрифтов Google Fonts: ключ => подпись.
     * @return array<string, string>
     */
    public static function googleFonts(): array
    {
        return array_map(
            static fn(array $preset): string => $preset['label'],
            self::GOOGLE_FONTS
        );
    }

    /**
     * Все пресеты шрифтов (системные + Google Fonts): ключ => подпись.
     * @return array<string, string>
     */
    public static function fonts(): array
    {
        return self::FONTS + self::googleFonts();
    }

    /**
     * Является ли шрифт пресетом Google Fonts.
     */
    public static function isGoogleFont(string $font): bool
    {
        return array_key_exists($font, self::GOOGLE_FONTS);
    }

    /**
     * Ссылка на стили Google Fonts для пресета или null, если это
     * не Google-шрифт. Формируется только из белого списка констант.
     */
    public static function googleFontUrl(string $font): ?string
    {
        if (!self::isGoogleFont($font)) {
            return null;
        }

        return self::GOOGLE_FONTS_BASE
            . '?family=' . self::GOOGLE_FONTS[$font]['family']
            . '&display=swap';
    }

    /**
     * Ссылка на стили Google Fonts для текущего шрифта сайта
     * или null, если шрифт не подключается из Google.
     */
    public function googleFontStylesheet(): ?string
    {
        return self::googleFontUrl($this->font);
    }

    /**
     * Человекочитаемое имя текущего шрифта (для предпросмотра в настройках).
     */
    public function fontLabel(): string
    {
        if (isset(self::FONTS[$this->font])) {
            return self::FONTS[$this->font];
        }

        if (isset(self::GOOGLE_FONTS[$this->font])) {
            return self::GOOGLE_FONTS[$this->font]['label'];
        }

        return $this->font;
    }

    /**
     * Готовый CSS-стек шрифта для подключения в font-family.
     *
     * Если в настройках хранится ключ пресета — возвращается его стек.
     * Иначе (старые данные или произвольное значение) значение используется
     * как есть с системным fallback.
     */
    public function fontStack(): string
    {
        return self::fontStackFor($this->font);
    }

    /**
     * CSS-стек для произвольного ключа/значения шрифта.
     */
    public static function fontStackFor(string $font): string
    {
        if (isset(self::FONT_STACKS[$font])) {
            return self::FONT_STACKS[$font];
        }

        return $font !== ''
            ? $font . ', system-ui, -apple-system, sans-serif'
            : self::FONT_STACKS['system-ui'];
    }

    /**
     * Пресеты цветовых схем: ключ => ['label' => ..., 'accent' => ...].
     * @return array<string, array{label: string, accent: string}>
     */
    public static function colorPresets(): array
    {
        return self::COLOR_PRESETS;
    }

    /**
     * Акцентный цвет пресета по ключу или null, если ключа нет.
     */
    public static function colorPresetAccent(string $key): ?string
    {
        return self::COLOR_PRESETS[$key]['accent'] ?? null;
    }

    /**
     * Проверяет, является ли строка допустимым hex-цветом (#rgb или #rrggbb).
     */
    public static function isValidColor(string $color): bool
    {
        return (bool) preg_match('/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', trim($color));
    }

    /**
     * Осветлённый/затемнённый вариант акцента — для hover-состояний.
     */
    public function accentHoverColor(): string
    {
        return self::shade($this->accentColor, -0.18);
    }

    /**
     * Полупрозрачный акцент — для фонов активных элементов.
     */
    public function accentSoftColor(): string
    {
        [$r, $g, $b] = self::rgbFromHex($this->accentColor);
        return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', 0.14)';
    }

    /**
     * Контрастный текст поверх акцентного цвета (чёрный или белый).
     */
    public function accentOnColor(): string
    {
        [$r, $g, $b] = self::rgbFromHex($this->accentColor);
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        return $luminance > 0.6 ? '#111827' : '#ffffff';
    }

    // ---------- Сеттеры ----------

    public function setTitle(string $title): void { $this->title = trim($title) ?: 'Мой сайт'; }
    public function setAccentColor(string $color): void { $this->accentColor = self::normalizeColor($color); }
    public function setFont(string $font): void { $this->font = self::normalizeFont($font); }
    public function setTheme(string $theme): void { $this->theme = self::normalizeTheme($theme); }
    public function setDescription(string $d): void { $this->description = $d; }
    public function setAuthor(string $a): void { $this->author = $a; }

    public function setLogo(string $logo): void { $this->logo = $logo; }
    public function setFavicon(string $favicon): void { $this->favicon = $favicon; }
    public function setFaviconIco(string $faviconIco): void { $this->faviconIco = $faviconIco; }
    public function setCustomCss(string $customCss): void { $this->customCss = self::normalizeCustomCss($customCss); }

    public function setShowLogoInHeader(bool $show): void { $this->showLogoInHeader = $show; }

    // ---------- Работа со страницами ----------

    /**
     * Все страницы сайта в порядке, заданном pageOrder.
     * Если какие-то страницы есть на диске, но их нет в pageOrder — они добавляются в конец.
     * Если какие-то слаги в pageOrder указывают на несуществующие файлы — они игнорируются.
     *
     * @return Page[]
     */
    public function pages(): array
    {
        $all = Page::loadAll(); // ['slug' => Page]

        $ordered = [];
        $known = [];

        foreach ($this->pageOrder as $slug) {
            if (isset($all[$slug])) {
                $ordered[$slug] = $all[$slug];
                $known[$slug] = true;
            }
        }

        // Добавляем те, которых нет в pageOrder
        foreach ($all as $slug => $page) {
            if (!isset($known[$slug])) {
                $ordered[$slug] = $page;
            }
        }

        return $ordered;
    }

    /**
     * Страница, назначенная главной.
     * Если homePage пуст или указывает на несуществующую страницу — берётся первая из списка.
     * Если страниц нет вообще — возвращает null.
     */
    public function home(): ?Page
    {
        $pages = $this->pages();

        if ($this->homePage !== '' && isset($pages[$this->homePage])) {
            return $pages[$this->homePage];
        }

        return $pages === [] ? null : reset($pages);
    }

    /**
     * Найти страницу по слагу. Возвращает null, если её нет.
     */
    public function pageBySlug(string $slug): ?Page
    {
        $pages = $this->pages();
        return $pages[$slug] ?? null;
    }

    /**
     * Установить порядок страниц. Принимает массив слагов.
     * Несуществующие слаги сохраняются, но при отображении игнорируются.
     */
    public function setPageOrder(array $slugs): void
    {
        $this->pageOrder = array_values(array_unique($slugs));
    }

    /**
     * Назначить главную страницу.
     */
    public function setHomePage(string $slug): void
    {
        if ($slug !== '' && !Page::isValidSlug($slug)) {
            throw new InvalidArgumentException('Недопустимый слаг: ' . $slug);
        }
        $this->homePage = $slug;
    }

    /**
     * Пересобрать pageOrder из фактических файлов страниц,
     * сохранив относительный порядок уже известных слагов.
     * Возвращает итоговый порядок.
     *
     * @return string[]
     */
    public function syncPageOrder(): array
    {
        $existing = array_keys(Page::loadAll());

        $ordered = [];
        foreach ($this->pageOrder as $slug) {
            if (in_array($slug, $existing, true)) {
                $ordered[] = $slug;
            }
        }
        foreach ($existing as $slug) {
            if (!in_array($slug, $ordered, true)) {
                $ordered[] = $slug;
            }
        }

        $this->pageOrder = $ordered;
        return $ordered;
    }

    // ---------- Приватные утилиты ----------

    private static function normalizeTheme(string $theme): string
    {
        return array_key_exists($theme, self::THEMES) ? $theme : 'auto';
    }

    /**
     * Нормализует шрифт: пресет (системный или Google Fonts)
     * или произвольное непустое значение.
     */
    private static function normalizeFont(string $font): string
    {
        $font = trim($font);
        if (array_key_exists($font, self::FONTS) || array_key_exists($font, self::GOOGLE_FONTS)) {
            return $font;
        }
        return $font !== '' ? $font : 'system-ui';
    }

    /**
     * Нормализует пользовательские CSS-стили.
     *
     * Ограничивает размер и не даёт стилевому блоку закрыться
     * досрочно: последовательность </style заменяется на безопасную.
     */
    private static function normalizeCustomCss(string $css): string
    {
        $css = str_replace("\r\n", "\n", $css);
        $css = str_replace("\r", "\n", $css);

        if (mb_strlen($css, 'UTF-8') > self::CUSTOM_CSS_MAX_LENGTH) {
            $css = mb_substr($css, 0, self::CUSTOM_CSS_MAX_LENGTH, 'UTF-8');
        }

        // Замена закрывающего тега: <\/style> не закрывает <style>,
        // но остаётся валидным CSS-символом (экранирование в строках).
        return str_ireplace('</style', '<\\/style', $css);
    }

    /**
     * Приводит цвет к виду #rrggbb. Невалидный цвет — дефолтный акцент.
     */
    private static function normalizeColor(string $color): string
    {
        $color = trim($color);

        if (preg_match('/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color, $m) !== 1) {
            return self::DEFAULT_ACCENT;
        }

        $hex = $m[1];
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return '#' . strtolower($hex);
    }

    /**
     * Разбирает #rrggbb в компоненты R, G, B.
     *
     * @return array{0:int,1:int,2:int}
     */
    private static function rgbFromHex(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * Изменяет яркость цвета. $amount от -1 (чёрный) до 1 (белый).
     */
    private static function shade(string $hex, float $amount): string
    {
        [$r, $g, $b] = self::rgbFromHex($hex);

        $target = $amount < 0 ? 0 : 255;
        $weight = min(1.0, abs($amount));

        $r = (int) round($r + ($target - $r) * $weight);
        $g = (int) round($g + ($target - $g) * $weight);
        $b = (int) round($b + ($target - $b) * $weight);

        return sprintf(
            '#%02x%02x%02x',
            max(0, min(255, $r)),
            max(0, min(255, $g)),
            max(0, min(255, $b))
        );
    }

    /**
     * Страницы, которые нужно показывать в навигации.
     * @return Page[]
     */
    public function navPages(): array
    {
        return array_filter($this->pages(), fn($page) => $page->showInNav());
    }
}