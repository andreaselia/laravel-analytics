<?php

namespace AndreasElia\Analytics;

use Detection\MobileDetect;
use Jaybizzle\CrawlerDetect\CrawlerDetect;

class Agent extends MobileDetect
{
    /** @var array<string, string> */
    protected static array $desktopDevices = [
        'Macintosh' => 'Macintosh',
    ];

    /** @var array<string, string> */
    protected static array $additionalOperatingSystems = [
        'Windows' => 'Windows',
        'Windows NT' => 'Windows NT',
        'OS X' => 'Mac OS X',
        'Debian' => 'Debian',
        'Ubuntu' => 'Ubuntu',
        'Macintosh' => 'PPC',
        'OpenBSD' => 'OpenBSD',
        'Linux' => 'Linux',
        'ChromeOS' => 'CrOS',
    ];

    /** @var array<string, string> */
    protected static array $additionalBrowsers = [
        'Opera Mini' => 'Opera Mini',
        'Opera' => 'Opera|OPR',
        'Edge' => 'Edge|Edg',
        'Coc Coc' => 'coc_coc_browser',
        'UCBrowser' => 'UCBrowser',
        'Vivaldi' => 'Vivaldi',
        'Chrome' => 'Chrome',
        'Firefox' => 'Firefox',
        'Safari' => 'Safari',
        'IE' => 'MSIE|IEMobile|MSIEMobile|Trident/[.0-9]+',
        'Netscape' => 'Netscape',
        'Mozilla' => 'Mozilla',
        'WeChat' => 'MicroMessenger',
    ];

    /** @var array<string, string|array<int, string>> */
    protected static array $additionalProperties = [
        // Operating systems
        'Windows' => 'Windows NT [VER]',
        'Windows NT' => 'Windows NT [VER]',
        'OS X' => 'OS X [VER]',
        'BlackBerryOS' => ['BlackBerry[\w]+/[VER]', 'BlackBerry.*Version/[VER]', 'Version/[VER]'],
        'AndroidOS' => 'Android [VER]',
        'ChromeOS' => 'CrOS x86_64 [VER]',

        // Browsers
        'Opera Mini' => 'Opera Mini/[VER]',
        'Opera' => [' OPR/[VER]', 'Opera Mini/[VER]', 'Version/[VER]', 'Opera [VER]'],
        'Netscape' => 'Netscape/[VER]',
        'Mozilla' => 'rv:[VER]',
        'IE' => ['IEMobile/[VER];', 'IEMobile [VER]', 'MSIE [VER];', 'rv:[VER]'],
        'Edge' => ['Edge/[VER]', 'Edg/[VER]', 'EdgA/[VER]', 'EdgiOS/[VER]'],
        'Vivaldi' => 'Vivaldi/[VER]',
        'Coc Coc' => 'coc_coc_browser/[VER]',
    ];

    /** @var array<string, string|array<int, string>>|null */
    protected static ?array $extendedRules = null;

    protected static ?CrawlerDetect $crawlerDetect = null;

    /**
     * Every detection rule, including the desktop devices, operating systems and browsers
     * this class adds on top of Mobile Detect's mobile-only rules. Used by is() and the
     * magic isXxx() methods. isMobile() and isTablet() keep using Mobile Detect's getRules().
     */
    public static function getDetectionRulesExtended(): array
    {
        return static::$extendedRules ??= static::mergeRules(
            static::$desktopDevices,
            static::$phoneDevices,
            static::$tabletDevices,
            static::$operatingSystems,
            static::$additionalOperatingSystems,
            static::$browsers,
            static::$additionalBrowsers,
        );
    }

    public function getCrawlerDetect(): CrawlerDetect
    {
        return static::$crawlerDetect ??= new CrawlerDetect;
    }

    public static function getBrowsers(): array
    {
        return static::mergeRules(static::$additionalBrowsers, static::$browsers);
    }

    public static function getOperatingSystems(): array
    {
        return static::mergeRules(static::$operatingSystems, static::$additionalOperatingSystems);
    }

    public static function getPlatforms(): array
    {
        return static::getOperatingSystems();
    }

    public static function getDesktopDevices(): array
    {
        return static::$desktopDevices;
    }

    public static function getProperties(): array
    {
        return static::mergeRules(static::$additionalProperties, static::$properties);
    }

    /**
     * The languages of the Accept-Language header, most preferred first.
     *
     * @return array<int, string>
     */
    public function languages(?string $acceptLanguage = null): array
    {
        $acceptLanguage ??= $this->getHttpHeader('HTTP_ACCEPT_LANGUAGE');

        if (! $acceptLanguage) {
            return [];
        }

        $languages = [];

        foreach (explode(',', $acceptLanguage) as $piece) {
            $parts = explode(';', $piece);
            $language = strtolower($parts[0]);
            $priority = empty($parts[1]) ? 1. : floatval(str_replace('q=', '', $parts[1]));

            $languages[$language] = $priority;
        }

        arsort($languages);

        return array_keys($languages);
    }

    public function browser(?string $userAgent = null): string|false
    {
        return $this->findDetectionRulesAgainstUA(static::getBrowsers(), $userAgent);
    }

    public function platform(?string $userAgent = null): string|false
    {
        return $this->findDetectionRulesAgainstUA(static::getPlatforms(), $userAgent);
    }

    public function device(?string $userAgent = null): string|false
    {
        $rules = static::mergeRules(
            static::getDesktopDevices(),
            static::getPhoneDevices(),
            static::getTabletDevices(),
        );

        return $this->findDetectionRulesAgainstUA($rules, $userAgent);
    }

    public function isDesktop(): bool
    {
        // Amazon CloudFront replaces the user agent, but says what the viewer is in a header.
        if ($this->getUserAgent() === 'Amazon CloudFront') {
            $isDesktop = $this->getHttpHeader('HTTP_CLOUDFRONT_IS_DESKTOP_VIEWER');

            if ($isDesktop !== null) {
                return $isDesktop === 'true';
            }
        }

        return ! $this->isMobile() && ! $this->isTablet() && ! $this->isRobot();
    }

    public function isPhone(): bool
    {
        return $this->isMobile() && ! $this->isTablet();
    }

    public function robot(?string $userAgent = null): string|false
    {
        if ($this->isRobot($userAgent)) {
            return ucfirst($this->getCrawlerDetect()->getMatches());
        }

        return false;
    }

    public function isRobot(?string $userAgent = null): bool
    {
        return $this->getCrawlerDetect()->isCrawler($userAgent ?? $this->getUserAgent());
    }

    public function deviceType(): string
    {
        // Crawlers come first: Googlebot's smartphone crawler sends a phone user agent.
        if ($this->isRobot()) {
            return 'robot';
        }

        if ($this->isDesktop()) {
            return 'desktop';
        }

        if ($this->isPhone()) {
            return 'phone';
        }

        if ($this->isTablet()) {
            return 'tablet';
        }

        return 'other';
    }

    /*
     * Mobile Detect 4 throws when no user agent has been set. A request without one is
     * simply nothing in particular here, so the checks below answer false instead.
     */

    public function isMobile(): bool
    {
        return $this->hasUserAgent() && parent::isMobile();
    }

    public function isTablet(): bool
    {
        return $this->hasUserAgent() && parent::isTablet();
    }

    public function is(string $ruleName): bool
    {
        return $this->hasUserAgent() && parent::is($ruleName);
    }

    /**
     * Also accepts false, so the result of browser() or platform() can be passed straight in.
     */
    public function version(string|false $propertyName, string $type = self::VERSION_TYPE_STRING): string|float|bool
    {
        if ($propertyName === false) {
            return false;
        }

        return parent::version($propertyName, $type);
    }

    /**
     * Mobile Detect resolves is() and the magic isXxx() methods through this method, so
     * matching against the extended rules here teaches them the desktop platforms and browsers.
     */
    protected function matchUserAgentWithRule(string $ruleName): bool
    {
        $rules = array_change_key_case(static::getDetectionRulesExtended());

        $regex = $rules[strtolower($ruleName)] ?? null;

        if (empty($regex)) {
            return false;
        }

        return $this->match($this->regex($regex), $this->getUserAgent() ?? '');
    }

    protected function findDetectionRulesAgainstUA(array $rules, ?string $userAgent = null): string|false
    {
        $userAgent ??= $this->getUserAgent() ?? '';

        foreach ($rules as $key => $regex) {
            if (empty($regex)) {
                continue;
            }

            if ($this->match($this->regex($regex), $userAgent)) {
                return (string) $key;
            }
        }

        return false;
    }

    /**
     * @param  string|array<int, string>  $regex
     */
    protected function regex(string|array $regex): string
    {
        return is_array($regex) ? implode('|', $regex) : $regex;
    }

    /**
     * Merge rule sets. A key present in more than one set keeps every regex, as a flat list.
     */
    protected static function mergeRules(array ...$all): array
    {
        $merged = [];

        foreach ($all as $rules) {
            foreach ($rules as $key => $value) {
                if (empty($merged[$key])) {
                    $merged[$key] = $value;
                } else {
                    $merged[$key] = array_merge((array) $merged[$key], (array) $value);
                }
            }
        }

        return $merged;
    }
}
