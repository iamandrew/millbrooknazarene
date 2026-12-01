<?php
defined('C5_EXECUTE') or die('Access Denied.');

use Concrete\Core\Support\Facade\Url;
use Concrete\Core\Support\Facade\Application;

$app = Application::getFacadeApplication();
$token = $app->make('token');

$publicUrl = static function (string $slug): string {
    return rtrim((string) \Core::getApplicationURL(), '/') . '/go/' . rawurlencode($slug);
};
?>

<div class="ml-links">
  <header class="ml-links__header">
    <div>
      <p class="ml-links__eyebrow">Millbrook Church</p>
      <h1 class="ml-links__title">Link &amp; QR Tools</h1>
      <p class="ml-links__lede">Create short church links, download QR codes, and track scans.</p>
    </div>
    <?php if (!empty($canManage) && !empty($user)) { ?>
      <div class="ml-links__user">
        <span><?= h($user->getUserName()) ?></span>
        <a class="ml-links__ghost" href="<?= h((string) Url::to('/login/logout')) ?>">Sign out</a>
      </div>
    <?php } ?>
  </header>

  <?php if (!empty($success)) { ?>
    <div class="ml-links__flash ml-links__flash--ok"><?= !empty($successIsHTML) ? $success : h($success) ?></div>
  <?php } ?>
  <?php if (!empty($error)) { ?>
    <div class="ml-links__flash ml-links__flash--err"><?= !empty($errorIsHTML) ? $error : h(is_object($error) ? (string) $error : $error) ?></div>
  <?php } ?>

  <?php if (!empty($needsLogin)) { ?>
    <section class="ml-links__panel ml-links__panel--login">
      <h2>Sign in to continue</h2>
      <p>Use your <strong>@millbrooknazarene.church</strong> or <strong>@millbrooknazarene.co.uk</strong> Google account.</p>
      <a class="ml-links__button ml-links__button--google" href="<?= h($googleAuthUrl) ?>">Continue with Google</a>
      <p class="ml-links__hint">Having trouble? You can also use the <a href="<?= h($loginUrl) ?>">site login page</a>.</p>
    </section>
  <?php } elseif (!empty($forbidden)) { ?>
    <section class="ml-links__panel">
      <h2>Access needed</h2>
      <p>Your account is signed in, but it is not in the Link Managers group. Ask a site admin to add you.</p>
    </section>
  <?php } elseif (!empty($mode)) { ?>
    <?php
      $isEdit = $mode === 'edit';
      $qrPreviewUrl = $isEdit
          ? (string) Url::to('/tools/links/qr/' . (int) $link['id'])
          : '';
    ?>
    <p class="ml-links__back"><a href="<?= h((string) Url::to('/tools/links')) ?>">← All links</a></p>

    <div class="ml-links__grid">
      <section class="ml-links__panel">
        <h2><?= $isEdit ? 'Edit link' : 'New link' ?></h2>
        <form method="post" action="<?= h((string) Url::to('/tools/links/save')) ?>" class="ml-links__form" data-ml-link-form>
          <input type="hidden" name="id" value="<?= (int) ($link['id'] ?? 0) ?>">
          <?= $token->output('millbrook_links_save') ?>

          <label>
            <span>Title</span>
            <input type="text" name="title" required value="<?= h($link['title']) ?>" maxlength="255">
          </label>

          <label>
            <span>Short path</span>
            <div class="ml-links__slug">
              <span class="ml-links__slug-prefix">/go/</span>
              <input type="text" name="slug" required pattern="[a-z0-9]+(?:-[a-z0-9]+)*" value="<?= h($link['slug']) ?>" data-ml-slug>
            </div>
            <small class="ml-links__hint" data-ml-slug-preview><?= h($publicUrl($link['slug'] ?: 'your-slug')) ?></small>
          </label>

          <label>
            <span>Destination URL</span>
            <input type="url" name="destination_url" required value="<?= h($link['destination_url']) ?>" placeholder="https://">
          </label>

          <div class="ml-links__colours">
            <label>
              <span>QR foreground</span>
              <input type="color" name="qr_foreground" value="<?= h($link['qr_foreground']) ?>" data-ml-fg>
            </label>
            <label>
              <span>QR background</span>
              <input type="color" name="qr_background" value="<?= h($link['qr_background']) ?>" data-ml-bg>
            </label>
          </div>
          <p class="ml-links__contrast" data-ml-contrast <?= !empty($contrast['warn']) ? 'data-warn="1"' : '' ?> <?= empty($contrast['ok']) ? 'data-bad="1"' : '' ?>>
            <?= h($contrast['message'] ?? '') ?>
          </p>

          <label class="ml-links__check">
            <input type="checkbox" name="qr_include_logo" value="1" <?= !empty($link['qr_include_logo']) ? 'checked' : '' ?> data-ml-logo>
            <span>Include church logo in the centre of the QR code</span>
          </label>

          <label class="ml-links__check">
            <input type="checkbox" name="is_active" value="1" <?= !empty($link['is_active']) ? 'checked' : '' ?>>
            <span>Active (public redirects work)</span>
          </label>

          <div class="ml-links__actions">
            <button type="submit" class="ml-links__button">Save link</button>
            <?php if ($isEdit) { ?>
              <button type="button" class="ml-links__ghost" data-ml-copy="<?= h($publicUrl($link['slug'])) ?>">Copy short URL</button>
            <?php } ?>
          </div>
        </form>

        <?php if ($isEdit) { ?>
          <form method="post" action="<?= h((string) Url::to('/tools/links/delete')) ?>" class="ml-links__danger" onsubmit="return confirm('Delete this link? Printed QR codes will stop working.');">
            <input type="hidden" name="id" value="<?= (int) $link['id'] ?>">
            <?= $token->output('millbrook_links_delete') ?>
            <button type="submit" class="ml-links__ghost ml-links__ghost--danger">Delete link</button>
          </form>
        <?php } ?>
      </section>

      <section class="ml-links__panel">
        <h2>QR preview</h2>
        <?php if ($isEdit) { ?>
          <div class="ml-links__qr">
            <img src="<?= h($qrPreviewUrl) ?>" alt="QR code preview" data-ml-qr-image data-base="<?= h($qrPreviewUrl) ?>">
          </div>
          <div class="ml-links__actions">
            <a class="ml-links__button" data-ml-qr-download href="<?= h($qrPreviewUrl . '?download=1') ?>">Download PNG</a>
          </div>
          <p class="ml-links__meta">
            Scans: <strong><?= (int) $link['hit_count'] ?></strong>
            <?php if (!empty($link['last_hit_at'])) { ?>
              · Last scan <?= h($link['last_hit_at']) ?>
            <?php } ?>
            <br>
            Created by <?= h($link['creator_name'] ?: 'Unknown') ?>
          </p>
        <?php } else { ?>
          <p class="ml-links__hint">Save the link to preview and download its QR code.</p>
        <?php } ?>

        <?php if ($isEdit && !empty($history)) { ?>
          <h3 class="ml-links__subtitle">History</h3>
          <ol class="ml-links__history">
            <?php foreach ($history as $entry) { ?>
              <li>
                <div class="ml-links__history-head">
                  <strong><?= h(ucfirst($entry['action'])) ?></strong>
                  <span><?= h($entry['created_at']) ?></span>
                </div>
                <div class="ml-links__history-meta">
                  <?= h($entry['actor_name'] ?: 'Unknown') ?>
                  <?php if (!empty($entry['actor_email'])) { ?>
                    · <?= h($entry['actor_email']) ?>
                  <?php } ?>
                </div>
                <?php if (!empty($entry['changes'])) { ?>
                  <ul>
                    <?php foreach ($entry['changes'] as $field => $change) { ?>
                      <li>
                        <code><?= h($field) ?></code>:
                        <?= h(is_bool($change['from'] ?? null) ? (($change['from'] ?? false) ? 'yes' : 'no') : (string) ($change['from'] ?? '')) ?>
                        →
                        <?= h(is_bool($change['to'] ?? null) ? (($change['to'] ?? false) ? 'yes' : 'no') : (string) ($change['to'] ?? '')) ?>
                      </li>
                    <?php } ?>
                  </ul>
                <?php } ?>
              </li>
            <?php } ?>
          </ol>
        <?php } ?>
      </section>
    </div>
  <?php } else { ?>
    <div class="ml-links__toolbar">
      <a class="ml-links__button" href="<?= h((string) Url::to('/tools/links/add')) ?>">New link</a>
    </div>

    <?php if (empty($links)) { ?>
      <section class="ml-links__panel">
        <h2>No links yet</h2>
        <p>Create a short link for a form, event page, or giving campaign, then download a QR code for print.</p>
      </section>
    <?php } else { ?>
      <div class="ml-links__table-wrap">
        <table class="ml-links__table">
          <thead>
            <tr>
              <th>Title</th>
              <th>Short URL</th>
              <th>Destination</th>
              <th>Creator</th>
              <th>Scans</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($links as $row) { ?>
              <tr>
                <td><?= h($row['title']) ?></td>
                <td>
                  <a href="<?= h($publicUrl($row['slug'])) ?>" target="_blank" rel="noopener"><?= h('/go/' . $row['slug']) ?></a>
                  <?php if (!empty($row['legacy_path'])) { ?>
                    <div class="ml-links__hint">also <?= h($row['legacy_path']) ?></div>
                  <?php } ?>
                </td>
                <td class="ml-links__dest"><a href="<?= h($row['destination_url']) ?>" target="_blank" rel="noopener"><?= h($row['destination_url']) ?></a></td>
                <td><?= h($row['creator_name']) ?></td>
                <td>
                  <?= (int) $row['hit_count'] ?>
                  <?php if (!empty($row['last_hit_at'])) { ?>
                    <div class="ml-links__hint"><?= h($row['last_hit_at']) ?></div>
                  <?php } ?>
                </td>
                <td><?= !empty($row['is_active']) ? 'Active' : 'Off' ?></td>
                <td class="ml-links__row-actions">
                  <a href="<?= h((string) Url::to('/tools/links/edit/' . $row['id'])) ?>">Edit</a>
                  <a href="<?= h((string) Url::to('/tools/links/qr/' . $row['id'] . '?download=1')) ?>">QR</a>
                  <button type="button" class="ml-links__linkish" data-ml-copy="<?= h($publicUrl($row['slug'])) ?>">Copy</button>
                </td>
              </tr>
            <?php } ?>
          </tbody>
        </table>
      </div>
    <?php } ?>
  <?php } ?>
</div>
