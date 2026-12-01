<?php
defined('C5_EXECUTE') or die('Access Denied.');

use Concrete\Core\Support\Facade\Url;
use Concrete\Core\Support\Facade\Application;

$app = Application::getFacadeApplication();
$token = $app->make('token');

$publicUrl = static function (string $slug): string {
    return rtrim((string) \Core::getApplicationURL(), '/') . '/go/' . rawurlencode($slug);
};

$hostLabel = static function (string $url): string {
    $host = parse_url($url, PHP_URL_HOST);

    return is_string($host) && $host !== '' ? $host : $url;
};

$fieldLabel = static function (string $field): string {
    $labels = [
        'slug' => 'Link ending',
        'title' => 'Name',
        'destination_url' => 'Destination',
        'qr_foreground' => 'QR colour',
        'qr_background' => 'Background colour',
        'qr_include_logo' => 'Church logo',
        'is_active' => 'Switched on',
        'legacy_path' => 'Old web address',
    ];

    return $labels[$field] ?? $field;
};

$valueLabel = static function ($value): string {
    if (is_bool($value)) {
        return $value ? 'yes' : 'no';
    }

    return (string) $value;
};
?>

<div class="ml-links">
  <header class="ml-links__header">
    <div>
      <p class="ml-links__eyebrow">Millbrook Church</p>
      <h1 class="ml-links__title">Link &amp; QR Tools</h1>
      <p class="ml-links__lede">Make a short church link, download a QR code for posters or handouts, and see how many people use it.</p>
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
      <p>Use your church Google account (<strong>@millbrooknazarene.church</strong> or <strong>@millbrooknazarene.co.uk</strong>).</p>
      <a class="ml-links__button ml-links__button--google" href="<?= h($googleAuthUrl) ?>">Continue with Google</a>
      <p class="ml-links__hint">Having trouble? You can also use the <a href="<?= h($loginUrl) ?>">site login page</a>.</p>
    </section>
  <?php } elseif (!empty($forbidden)) { ?>
    <section class="ml-links__panel">
      <h2>Access needed</h2>
      <p>You’re signed in, but you don’t have permission to manage links yet. Ask a site admin to add you to Link Managers.</p>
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
        <h2><?= $isEdit ? 'Edit this link' : 'Create a new link' ?></h2>
        <p class="ml-links__panel-intro">Fill in the details on the left. The QR code preview updates on the right after you save.</p>
        <form method="post" action="<?= h((string) Url::to('/tools/links/save')) ?>" class="ml-links__form" data-ml-link-form>
          <input type="hidden" name="id" value="<?= (int) ($link['id'] ?? 0) ?>">
          <?= $token->output('millbrook_links_save') ?>

          <label>
            <span>Name</span>
            <input type="text" name="title" required value="<?= h($link['title']) ?>" maxlength="255" placeholder="e.g. Men's Festive Chip">
            <small class="ml-links__hint">A clear name for your team, shown in this list only.</small>
          </label>

          <label>
            <span>Link ending</span>
            <div class="ml-links__slug">
              <span class="ml-links__slug-prefix">/go/</span>
              <input type="text" name="slug" required pattern="[a-z0-9]+(?:-[a-z0-9]+)*" value="<?= h($link['slug']) ?>" data-ml-slug placeholder="mens-festive-chip">
            </div>
            <small class="ml-links__hint">
              Use lowercase letters, numbers and hyphens.
              People will open:
              <strong data-ml-slug-preview><?= h($publicUrl($link['slug'] ?: 'your-link')) ?></strong>
            </small>
          </label>

          <label>
            <span>Where should it take people?</span>
            <input type="url" name="destination_url" required value="<?= h($link['destination_url']) ?>" placeholder="Paste the Google Form or webpage link here">
            <small class="ml-links__hint">You can change this later without reprinting the QR code.</small>
          </label>

          <fieldset class="ml-links__fieldset">
            <legend>QR code look</legend>
            <div class="ml-links__colours">
              <label>
                <span>Pattern colour</span>
                <input type="color" name="qr_foreground" value="<?= h($link['qr_foreground']) ?>" data-ml-fg>
              </label>
              <label>
                <span>Background colour</span>
                <input type="color" name="qr_background" value="<?= h($link['qr_background']) ?>" data-ml-bg>
              </label>
            </div>
            <p class="ml-links__contrast" data-ml-contrast <?= !empty($contrast['warn']) ? 'data-warn="1"' : '' ?> <?= empty($contrast['ok']) ? 'data-bad="1"' : '' ?>>
              <?= h($contrast['message'] ?? '') ?>
            </p>

            <label class="ml-links__check">
              <input type="checkbox" name="qr_include_logo" value="1" <?= !empty($link['qr_include_logo']) ? 'checked' : '' ?> data-ml-logo>
              <span>Put the church logo in the middle</span>
            </label>
          </fieldset>

          <label class="ml-links__check">
            <input type="checkbox" name="is_active" value="1" <?= !empty($link['is_active']) ? 'checked' : '' ?>>
            <span>Switch this link on so people can use it</span>
          </label>

          <div class="ml-links__actions">
            <button type="submit" class="ml-links__button"><?= $isEdit ? 'Save changes' : 'Create link' ?></button>
            <?php if ($isEdit) { ?>
              <button type="button" class="ml-links__button ml-links__button--quiet" data-ml-copy="<?= h($publicUrl($link['slug'])) ?>">Copy church link</button>
            <?php } ?>
          </div>
        </form>

        <?php if ($isEdit) { ?>
          <form method="post" action="<?= h((string) Url::to('/tools/links/delete')) ?>" class="ml-links__danger" onsubmit="return confirm('Delete this link? Any printed QR codes for it will stop working.');">
            <input type="hidden" name="id" value="<?= (int) $link['id'] ?>">
            <?= $token->output('millbrook_links_delete') ?>
            <button type="submit" class="ml-links__ghost ml-links__ghost--danger">Delete this link</button>
          </form>
        <?php } ?>
      </section>

      <section class="ml-links__panel">
        <h2>QR code</h2>
        <?php if ($isEdit) { ?>
          <div class="ml-links__qr">
            <img src="<?= h($qrPreviewUrl) ?>" alt="QR code preview" data-ml-qr-image data-base="<?= h($qrPreviewUrl) ?>">
          </div>
          <div class="ml-links__actions">
            <a class="ml-links__button" data-ml-qr-download-png href="<?= h($qrPreviewUrl . '?download=1&format=png') ?>">Download image</a>
            <a class="ml-links__button ml-links__button--quiet" data-ml-qr-download-svg href="<?= h($qrPreviewUrl . '?download=1&format=svg') ?>">Download for print</a>
          </div>
          <p class="ml-links__hint">Use <strong>image</strong> for WhatsApp, email or slides. Use <strong>for print</strong> when sending to a designer or print shop.</p>
          <p class="ml-links__meta">
            <span><strong><?= (int) $link['hit_count'] ?></strong> times opened</span>
            <?php if (!empty($link['last_hit_at'])) { ?>
              <span>Last used <?= h($link['last_hit_at']) ?></span>
            <?php } ?>
            <span>Created by <?= h($link['creator_name'] ?: 'Unknown') ?></span>
          </p>
        <?php } else { ?>
          <p class="ml-links__hint">Create the link first, then you can download the QR code here.</p>
        <?php } ?>

        <?php if ($isEdit && !empty($history)) { ?>
          <h3 class="ml-links__subtitle">Change history</h3>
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
                        <?= h($fieldLabel($field)) ?>:
                        <?= h($valueLabel($change['from'] ?? '')) ?>
                        →
                        <?= h($valueLabel($change['to'] ?? '')) ?>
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
      <a class="ml-links__button" href="<?= h((string) Url::to('/tools/links/add')) ?>">Create a new link</a>
    </div>

    <?php if (empty($links)) { ?>
      <section class="ml-links__panel">
        <h2>No links yet</h2>
        <p>Create one for a form, event page or giving campaign, then download a QR code for posters and handouts.</p>
      </section>
    <?php } else { ?>
      <div class="ml-links__list">
        <?php foreach ($links as $row) { ?>
          <?php
            $rowUrl = $publicUrl($row['slug']);
            $qrBase = (string) Url::to('/tools/links/qr/' . $row['id']);
          ?>
          <article class="ml-links__card">
            <div class="ml-links__card-main">
              <div class="ml-links__card-top">
                <h2 class="ml-links__card-title"><?= h($row['title']) ?></h2>
                <span class="ml-links__badge <?= !empty($row['is_active']) ? 'ml-links__badge--on' : 'ml-links__badge--off' ?>">
                  <?= !empty($row['is_active']) ? 'On' : 'Off' ?>
                </span>
              </div>

              <div class="ml-links__card-url">
                <a href="<?= h($rowUrl) ?>" target="_blank" rel="noopener"><?= h('/go/' . $row['slug']) ?></a>
                <?php if (!empty($row['legacy_path'])) { ?>
                  <span class="ml-links__hint">also <?= h($row['legacy_path']) ?></span>
                <?php } ?>
              </div>

              <a class="ml-links__card-dest" href="<?= h($row['destination_url']) ?>" target="_blank" rel="noopener" title="<?= h($row['destination_url']) ?>">
                Goes to <?= h($hostLabel($row['destination_url'])) ?>
              </a>

              <p class="ml-links__card-meta">
                <span>Created by <?= h($row['creator_name']) ?></span>
                <span><?= (int) $row['hit_count'] ?> opens</span>
                <?php if (!empty($row['last_hit_at'])) { ?>
                  <span>Last used <?= h($row['last_hit_at']) ?></span>
                <?php } ?>
              </p>
            </div>

            <div class="ml-links__card-actions">
              <a class="ml-links__button ml-links__button--quiet" href="<?= h((string) Url::to('/tools/links/edit/' . $row['id'])) ?>">Edit</a>
              <a class="ml-links__button ml-links__button--quiet" href="<?= h($qrBase . '?download=1&format=png') ?>">Image</a>
              <a class="ml-links__button ml-links__button--quiet" href="<?= h($qrBase . '?download=1&format=svg') ?>">Print file</a>
              <button type="button" class="ml-links__button ml-links__button--quiet" data-ml-copy="<?= h($rowUrl) ?>">Copy link</button>
            </div>
          </article>
        <?php } ?>
      </div>
    <?php } ?>
  <?php } ?>
</div>
