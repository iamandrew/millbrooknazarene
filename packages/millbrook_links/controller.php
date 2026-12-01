<?php

namespace Concrete\Package\MillbrookLinks;

use Concrete\Core\Authentication\AuthenticationType;
use Concrete\Core\Package\Package;
use Concrete\Core\Page\Single as SinglePage;
use Concrete\Core\Support\Facade\Route;
use Concrete\Core\User\Group\Group;
use Concrete\Core\User\User;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class Controller extends Package
{
    protected $pkgHandle = 'millbrook_links';
    protected $appVersionRequired = '9.4.0';
    protected $pkgVersion = '1.0.3';
    protected $pkgAutoloaderRegistries = [
        'src' => 'Concrete\Package\MillbrookLinks',
    ];

    public function getPackageName()
    {
        return t('Millbrook Links');
    }

    public function getPackageDescription()
    {
        return t('Short links, QR codes, and scan tracking for Millbrook Church.');
    }

    public function on_start()
    {
        $autoload = $this->getPackagePath() . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }

        $this->registerRedirectRoutes();
    }

    public function install()
    {
        $package = parent::install();
        $this->installGroupAndPage($package);
        $this->configureGoogleAuth();
        $this->seedLegacyRedirects();

        return $package;
    }

    public function upgrade()
    {
        parent::upgrade();
        $this->installGroupAndPage($this);
        $this->configureGoogleAuth();
        $this->seedLegacyRedirects();
    }

    private function installGroupAndPage($package): void
    {
        $group = Group::getByName(Access::GROUP_NAME);
        if (!$group) {
            Group::add(Access::GROUP_NAME, t('Can manage short links and QR codes at /tools/links'), false, $package);
        }

        SinglePage::add('/tools', $package);
        $page = SinglePage::add('/tools/links', $package);
        if ($page && !$page->isError()) {
            $page->update(['cName' => t('Link Tools')]);
            try {
                $page->setAttribute('exclude_nav', true);
            } catch (\Throwable $e) {
                // Navigation exclude attribute may not exist on all installs.
            }
        }
    }

    private function configureGoogleAuth(): void
    {
        try {
            $type = AuthenticationType::getByHandle('google');
        } catch (\Throwable $e) {
            return;
        }

        if (!$type) {
            return;
        }

        try {
            $type->enable();
        } catch (\Throwable $e) {
            // Already enabled or unavailable in this environment.
        }

        $group = Access::group();
        $config = $this->app->make('config');
        $config->save('auth.google.registration.enabled', true);
        if ($group) {
            $config->save('auth.google.registration.group', (int) $group->getGroupID());
        }
        $config->save('auth.google.email_filters.allowlist', [
            '~^millbrooknazarene\\.church$~i',
            '~^millbrooknazarene\\.co\\.uk$~i',
        ]);
        $config->save('auth.google.email_filters.denylist', [
            ['~.*~', t('Only millbrooknazarene.church or millbrooknazarene.co.uk Google accounts can sign in to Link Tools.')],
        ]);
    }

    private function seedLegacyRedirects(): void
    {
        $repo = new LinkRepository();
        if ($repo->findBySlug('mens-festive-chip')) {
            return;
        }

        $user = new User();
        if (!$user->isRegistered()) {
            // Install context may not have a session user; insert directly.
            $db = $this->app->make('database')->connection();
            $now = date('Y-m-d H:i:s');
            $db->insert('MillbrookLinks', [
                'slug' => 'mens-festive-chip',
                'title' => 'Men\'s Festive Chip',
                'destination_url' => 'https://docs.google.com/forms/d/e/1FAIpQLSf9VhSSnk1_QjcxK-KIzWmuUJnae8hukMT6ZSwyjaWoZWW-8w/viewform',
                'legacy_path' => '/mens-festive-chip',
                'qr_foreground' => '#000000',
                'qr_background' => '#FFFFFF',
                'qr_include_logo' => 0,
                'is_active' => 1,
                'hit_count' => 0,
                'last_hit_at' => null,
                'created_by' => null,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        $repo->create([
            'slug' => 'mens-festive-chip',
            'title' => 'Men\'s Festive Chip',
            'destination_url' => 'https://docs.google.com/forms/d/e/1FAIpQLSf9VhSSnk1_QjcxK-KIzWmuUJnae8hukMT6ZSwyjaWoZWW-8w/viewform',
            'legacy_path' => '/mens-festive-chip',
            'qr_foreground' => '#000000',
            'qr_background' => '#FFFFFF',
            'qr_include_logo' => false,
            'is_active' => true,
        ], $user);
    }

    private function registerRedirectRoutes(): void
    {
        Route::register(
            '/go/{slug}',
            static function ($slug) {
                return self::handleRedirectBySlug((string) $slug);
            },
            'millbrook_links_go',
            [],
            [],
            '',
            [],
            ['GET', 'HEAD']
        );

        try {
            $db = $this->app->make('database')->connection();
            if ($db->tableExists('MillbrookLinks')) {
                $paths = $db->fetchFirstColumn(
                    'SELECT legacy_path FROM MillbrookLinks WHERE legacy_path IS NOT NULL AND legacy_path <> \'\''
                );
                foreach ($paths as $path) {
                    if (!is_string($path) || $path === '' || $path[0] !== '/') {
                        continue;
                    }
                    $handle = 'millbrook_links_legacy_' . trim(str_replace('/', '_', $path), '_');
                    Route::register(
                        $path,
                        static function () use ($path) {
                            return self::handleRedirectByLegacy($path);
                        },
                        $handle,
                        [],
                        [],
                        '',
                        [],
                        ['GET', 'HEAD']
                    );
                }
            }
        } catch (\Throwable $e) {
            // Package tables may not exist yet during early bootstrap.
        }
    }

    public static function handleRedirectBySlug(string $slug): Response
    {
        $repo = new LinkRepository();
        $link = $repo->findActiveBySlug($slug);
        if (!$link) {
            return new Response('Link not found.', 404);
        }

        $repo->recordHit($link);

        return new RedirectResponse($link['destination_url'], 302);
    }

    public static function handleRedirectByLegacy(string $path): Response
    {
        $repo = new LinkRepository();
        $link = $repo->findActiveByLegacyPath($path);
        if (!$link) {
            // Fall back to slug without leading slash for resilience.
            $link = $repo->findActiveBySlug(ltrim($path, '/'));
        }
        if (!$link) {
            return new Response('Link not found.', 404);
        }

        $repo->recordHit($link);

        return new RedirectResponse($link['destination_url'], 302);
    }
}
