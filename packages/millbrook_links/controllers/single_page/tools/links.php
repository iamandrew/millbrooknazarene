<?php

namespace Concrete\Package\MillbrookLinks\Controller\SinglePage\Tools;

use Concrete\Core\Http\ResponseFactoryInterface;
use Concrete\Core\Page\Controller\PageController;
use Concrete\Core\Support\Facade\Url;
use Concrete\Core\User\PostLoginLocation;
use Concrete\Core\User\User;
use Concrete\Package\MillbrookLinks\Access;
use Concrete\Package\MillbrookLinks\AuditLogger;
use Concrete\Package\MillbrookLinks\Contrast;
use Concrete\Package\MillbrookLinks\LinkRepository;
use Concrete\Package\MillbrookLinks\QrGenerator;
use Exception;
use Symfony\Component\HttpFoundation\Response;

class Links extends PageController
{
    public function view()
    {
        $this->prepareChrome();
        $user = new User();

        if (!$user->isRegistered()) {
            $this->setLoginPrompt();

            return;
        }

        if (!Access::canManage($user)) {
            $this->set('forbidden', true);

            return;
        }

        $repo = new LinkRepository();
        $this->set('links', $repo->all());
        $this->set('canManage', true);
        $this->set('user', $user);
    }

    public function add()
    {
        if (!$this->requireManager()) {
            return;
        }

        $this->prepareChrome();
        $this->set('mode', 'add');
        $this->set('link', $this->blankLink());
        $this->set('history', []);
        $this->set('contrast', Contrast::evaluate('#000000', '#FFFFFF'));
    }

    public function edit($id = null)
    {
        if (!$this->requireManager()) {
            return;
        }

        $link = (new LinkRepository())->find((int) $id);
        if (!$link) {
            $this->flash('error', t('We could not find that link.'));
            $this->redirect('/tools/links');

            return;
        }

        $this->prepareChrome();
        $this->set('mode', 'edit');
        $this->set('link', $link);
        $this->set('history', (new AuditLogger($this->app->make('database')->connection()))->forLink((int) $link['id']));
        $this->set('contrast', Contrast::evaluate($link['qr_foreground'], $link['qr_background']));
    }

    public function save()
    {
        if (!$this->requireManager()) {
            return;
        }

        $token = $this->app->make('token');
        if (!$token->validate('millbrook_links_save')) {
            $this->flash('error', $token->getErrorMessage());
            $this->redirect('/tools/links');

            return;
        }

        $id = (int) $this->request->request->get('id', 0);
        $data = $this->readForm();
        $errors = $this->validate($data, $id ?: null);
        if ($errors) {
            $this->flash('error', implode(' ', $errors));
            $this->redirect($id ? '/tools/links/edit/' . $id : '/tools/links/add');

            return;
        }

        $repo = new LinkRepository();
        $user = new User();

        if ($id) {
            $existing = $repo->find($id);
            if (!$existing) {
                $this->flash('error', t('We could not find that link.'));
                $this->redirect('/tools/links');

                return;
            }
            $link = $repo->update($existing, $data, $user);
            $this->flash('success', t('Your changes have been saved.'));
        } else {
            $link = $repo->create($data, $user);
            $this->flash('success', t('Your link is ready. You can download the QR code now.'));
        }

        $this->redirect('/tools/links/edit/' . $link['id']);
    }

    public function delete()
    {
        if (!$this->requireManager()) {
            return;
        }

        $token = $this->app->make('token');
        if (!$token->validate('millbrook_links_delete')) {
            $this->flash('error', $token->getErrorMessage());
            $this->redirect('/tools/links');

            return;
        }

        $id = (int) $this->request->request->get('id', 0);
        $repo = new LinkRepository();
        $link = $repo->find($id);
        if (!$link) {
            $this->flash('error', t('We could not find that link.'));
            $this->redirect('/tools/links');

            return;
        }

        $repo->delete($link, new User());
        $this->flash('success', t('The link has been deleted.'));
        $this->redirect('/tools/links');
    }

    public function qr($id = null)
    {
        if (!$this->requireManager()) {
            return new Response('Forbidden', 403);
        }

        $link = (new LinkRepository())->find((int) $id);
        if (!$link) {
            return new Response('Not found', 404);
        }

        $download = (string) $this->request->query->get('download', '') === '1';
        $format = strtolower((string) $this->request->query->get('format', 'png'));
        if (!in_array($format, ['png', 'svg'], true)) {
            $format = 'png';
        }
        $fg = (string) $this->request->query->get('fg', $link['qr_foreground']);
        $bg = (string) $this->request->query->get('bg', $link['qr_background']);
        $logo = $this->request->query->has('logo')
            ? ((string) $this->request->query->get('logo') === '1')
            : !empty($link['qr_include_logo']);

        try {
            $generator = new QrGenerator();
            $body = $format === 'svg'
                ? $generator->svg($this->publicUrl($link['slug']), $fg, $bg, $logo)
                : $generator->png($this->publicUrl($link['slug']), $fg, $bg, $logo);
        } catch (Exception $e) {
            return new Response($e->getMessage(), 400);
        }

        $headers = [
            'Content-Type' => $format === 'svg' ? 'image/svg+xml; charset=utf-8' : 'image/png',
            'Cache-Control' => 'no-store',
        ];
        if ($download) {
            $headers['Content-Disposition'] = 'attachment; filename="millbrook-' . $link['slug'] . '-qr.' . $format . '"';
        }

        return $this->app->make(ResponseFactoryInterface::class)->create($body, 200, $headers);
    }

    public function contrast_check()
    {
        if (!$this->requireManager()) {
            return $this->app->make(ResponseFactoryInterface::class)->json([
                'ok' => false,
                'warn' => false,
                'ratio' => null,
                'message' => t('Sign in required.'),
            ], 403);
        }

        $fg = (string) $this->request->request->get('fg', '#000000');
        $bg = (string) $this->request->request->get('bg', '#FFFFFF');
        $result = Contrast::evaluate($fg, $bg);

        return $this->app->make(ResponseFactoryInterface::class)->json($result);
    }

    private function requireManager(): bool
    {
        $this->prepareChrome();
        $user = new User();
        if (!$user->isRegistered()) {
            $this->setLoginPrompt();

            return false;
        }

        if (!Access::canManage($user)) {
            $this->set('forbidden', true);

            return false;
        }

        $this->set('canManage', true);
        $this->set('user', $user);

        return true;
    }

    private function setLoginPrompt(): void
    {
        $pll = $this->app->make(PostLoginLocation::class);
        $pll->setSessionPostLoginUrl((string) Url::to('/tools/links'));

        $this->set('needsLogin', true);
        $this->set('googleAuthUrl', (string) Url::to('/ccm/system/authentication/oauth2/google/attempt_auth'));
        $this->set('loginUrl', (string) Url::to('/login'));
    }

    private function prepareChrome(): void
    {
        $this->setTheme('millbrook');
        $this->requireAsset('css', 'font-awesome');
        $this->addHeaderItem('<link rel="stylesheet" href="' . h($this->getPackageFileURL('css/tools.css')) . '">');
        $this->addFooterItem('<script src="' . h($this->getPackageFileURL('js/tools.js')) . '" defer></script>');
    }

    private function getPackageFileURL(string $relative): string
    {
        return rtrim(REL_DIR_PACKAGES, '/') . '/millbrook_links/' . ltrim($relative, '/');
    }

    private function blankLink(): array
    {
        return [
            'id' => null,
            'slug' => '',
            'title' => '',
            'destination_url' => '',
            'legacy_path' => null,
            'qr_foreground' => '#000000',
            'qr_background' => '#FFFFFF',
            'qr_include_logo' => false,
            'is_active' => true,
            'hit_count' => 0,
            'last_hit_at' => null,
            'creator_name' => '',
        ];
    }

    private function readForm(): array
    {
        $slug = strtolower(trim((string) $this->request->request->get('slug', '')));
        $slug = preg_replace('/[^a-z0-9-]+/', '-', $slug);
        $slug = trim($slug, '-');

        $fg = Contrast::normalizeHex((string) $this->request->request->get('qr_foreground', '#000000')) ?: '#000000';
        $bg = Contrast::normalizeHex((string) $this->request->request->get('qr_background', '#FFFFFF')) ?: '#FFFFFF';

        return [
            'slug' => $slug,
            'title' => trim((string) $this->request->request->get('title', '')),
            'destination_url' => trim((string) $this->request->request->get('destination_url', '')),
            'qr_foreground' => $fg,
            'qr_background' => $bg,
            'qr_include_logo' => (bool) $this->request->request->get('qr_include_logo'),
            'is_active' => (bool) $this->request->request->get('is_active'),
        ];
    }

    private function validate(array $data, ?int $exceptId): array
    {
        $errors = [];
        if ($data['title'] === '') {
            $errors[] = t('Please enter a name for this link.');
        }
        if ($data['slug'] === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $data['slug'])) {
            $errors[] = t('The link ending can only use lowercase letters, numbers and hyphens.');
        }
        if (!filter_var($data['destination_url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $data['destination_url'])) {
            $errors[] = t('Please paste a full web address starting with https://');
        }

        $reserved = ['tools', 'go', 'login', 'dashboard', 'ccm', 'index.php', 'giving', 'contact'];
        if (in_array($data['slug'], $reserved, true)) {
            $errors[] = t('That link ending is reserved. Please choose another.');
        }

        $repo = new LinkRepository();
        if ($repo->slugExists($data['slug'], $exceptId)) {
            $errors[] = t('That link ending is already used by another link.');
        }

        $contrast = Contrast::evaluate($data['qr_foreground'], $data['qr_background']);
        if (!$contrast['ok']) {
            $errors[] = $contrast['message'];
        }

        return $errors;
    }

    public function publicUrl(string $slug): string
    {
        return rtrim((string) \Core::getApplicationURL(), '/') . '/go/' . rawurlencode($slug);
    }
}
