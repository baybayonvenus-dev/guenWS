<?php
declare(strict_types=1);

require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/uploads.php';

$admin = require_admin();

if (post_too_large()) {
    flash('error', 'Image is larger than 5 MB.');
    redirect('gallery.php');
}

$errors = [];
$old = ['caption' => '', 'subtitle' => '', 'category' => 'nature'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'delete') {
        $path = delete_gallery_photo((int) ($_POST['id'] ?? 0));
        delete_uploaded_file($path);
        flash($path === null ? 'error' : 'success', $path === null ? 'Photo not found.' : 'Photo deleted.');
        redirect('gallery.php');
    }
    if ($action === 'upload') {
        $old = ['caption' => trim((string) ($_POST['caption'] ?? '')), 'subtitle' => trim((string) ($_POST['subtitle'] ?? '')),
            'category' => (string) ($_POST['category'] ?? '')];
        if (mb_strlen($old['caption']) < 2 || mb_strlen($old['caption']) > 120) {
            $errors['caption'] = 'Caption must be 2–120 characters.';
        }
        if (mb_strlen($old['subtitle']) > 160) {
            $errors['subtitle'] = 'Subtitle can be up to 160 characters.';
        }
        if (!isset(GALLERY_CATEGORIES[$old['category']])) {
            $errors['category'] = 'Pick a category.';
        }
        if ($errors === []) {
            $stored = store_image($_FILES['photo'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'gallery');
            if (isset($stored['error'])) {
                $errors['photo'] = $stored['error'];
            } else {
                add_gallery_photo($stored['path'], $old['caption'], $old['category'], $old['subtitle']);
                flash('success', 'Photo added to the gallery.');
                redirect('gallery.php');
            }
        }
    }
}
$photos = gallery_photos();
$photoCount = count($photos);
$categoryIcons = [
    'nature' => 'fa-mountain-sun',
    'activities' => 'fa-person-hiking',
    'accommodations' => 'fa-house-chimney',
];
$categoryCounts = ['all' => $photoCount];
foreach (GALLERY_CATEGORIES as $key => $_label) {
    $categoryCounts[$key] = 0;
}
foreach ($photos as $p) {
    $cat = (string) ($p['category'] ?? '');
    if (isset($categoryCounts[$cat])) {
        $categoryCounts[$cat]++;
    }
}
$openUploadModal = $errors !== [] || (($_GET['upload'] ?? '') === '1');
$selectedCategoryIcon = $categoryIcons[$old['category']] ?? 'fa-tags';

$headActions = '<div class="adm-gallery-head-actions">'
    . '<a class="btn-outline" href="../html/gallery.php" target="_blank" rel="noopener"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> View gallery</a>'
    . '<a class="btn-solid" href="gallery.php?upload=1" data-modal-open="gallery-upload-modal"><i class="fas fa-cloud-arrow-up" aria-hidden="true"></i> Upload photo</a>'
    . '</div>';

admin_page_start('Gallery', 'gallery', $admin);
admin_page_head('fa-images', 'Gallery', 'Curate and organize photos shown on the public gallery page', $headActions);
?>
<div class="adm-gallery">
  <?php if ($photos !== []): ?>
  <section class="panel-card adm-toolbar-card adm-gallery-toolbar" aria-label="Filter gallery photos">
    <div class="adm-toolbar-top">
      <div class="adm-status-chips" role="group" aria-label="Filter photos by category">
        <button type="button" class="adm-status-chip active" data-gallery-filter="all" aria-pressed="true">
          <i class="fas fa-layer-group" aria-hidden="true"></i>
          <span>All</span>
          <span class="adm-chip-count adm-count-tabular"><?= $photoCount ?></span>
        </button>
        <?php foreach (GALLERY_CATEGORIES as $key => $label): ?>
        <button type="button" class="adm-status-chip" data-gallery-filter="<?= h($key) ?>" aria-pressed="false">
          <i class="fas <?= h($categoryIcons[$key] ?? 'fa-tag') ?>" aria-hidden="true"></i>
          <span><?= h($label) ?></span>
          <span class="adm-chip-count adm-count-tabular"><?= $categoryCounts[$key] ?></span>
        </button>
        <?php endforeach; ?>
      </div>
      <div class="adm-gallery-search">
        <div class="adm-search-input">
          <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
          <input id="gallery-search" type="search" placeholder="Search caption or subtitle..." aria-label="Search photos by caption or subtitle">
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <section class="panel-card adm-gallery-panel">
    <header class="panel-head">
      <h2><i class="fas fa-photo-film" aria-hidden="true"></i> Photo collection</h2>
      <span class="pill pill-info adm-count-tabular" id="gallery-visible-count" data-total="<?= $photoCount ?>">
        <i class="fas fa-images" aria-hidden="true"></i>
        <span><?= $photoCount ?> <?= $photoCount === 1 ? 'photo' : 'photos' ?></span>
      </span>
    </header>
    <?php if ($photos === []): ?>
      <?php admin_empty(
          'fa-images',
          'No photos yet.',
          'Upload your first resort photo to display it on the public gallery page.',
          '<a class="btn-solid" href="gallery.php?upload=1" data-modal-open="gallery-upload-modal"><i class="fas fa-cloud-arrow-up" aria-hidden="true"></i> Upload first photo</a>'
      ); ?>
    <?php else: ?>
    <div class="adm-gallery-grid" id="gallery-grid">
      <?php foreach ($photos as $p):
          $catKey = (string) ($p['category'] ?? '');
          $catLabel = GALLERY_CATEGORIES[$catKey] ?? $catKey;
          $catIcon = $categoryIcons[$catKey] ?? 'fa-tag';
          $subtitleText = (string) ($p['subtitle'] ?? '');
          $searchIndex = mb_strtolower(trim($p['caption'] . ' ' . $subtitleText));
      ?>
      <article class="adm-gallery-card" data-category="<?= h($catKey) ?>" data-search="<?= h($searchIndex) ?>">
        <div class="adm-gallery-media">
          <img src="../<?= h($p['file_path']) ?>" alt="<?= h($p['caption']) ?>" loading="lazy">
          <span class="adm-gallery-badge"><i class="fas <?= h($catIcon) ?>" aria-hidden="true"></i> <?= h($catLabel) ?></span>
          <button type="button" class="adm-gallery-zoom"
            data-lightbox-open
            data-src="../<?= h($p['file_path']) ?>"
            data-caption="<?= h($p['caption']) ?>"
            data-subtitle="<?= h($subtitleText) ?>"
            data-category-label="<?= h($catLabel) ?>"
            data-category-icon="<?= h($catIcon) ?>"
            aria-label="Preview <?= h($p['caption']) ?>">
            <i class="fas fa-expand" aria-hidden="true"></i>
          </button>
        </div>
        <div class="adm-gallery-body">
          <strong class="adm-gallery-title"><?= h($p['caption']) ?></strong>
          <?php if ($subtitleText !== ''): ?>
          <p class="adm-gallery-sub"><?= h($subtitleText) ?></p>
          <?php else: ?>
          <p class="adm-gallery-sub adm-gallery-sub-empty"><i class="fas fa-minus" aria-hidden="true"></i> No subtitle</p>
          <?php endif; ?>
        </div>
        <footer class="adm-gallery-foot">
          <button type="button" class="btn-outline btn-mini adm-gallery-view-btn"
            data-lightbox-open
            data-src="../<?= h($p['file_path']) ?>"
            data-caption="<?= h($p['caption']) ?>"
            data-subtitle="<?= h($subtitleText) ?>"
            data-category-label="<?= h($catLabel) ?>"
            data-category-icon="<?= h($catIcon) ?>">
            <i class="fas fa-eye" aria-hidden="true"></i> Preview
          </button>
          <form method="POST" action="gallery.php" data-confirm-title="Delete this photo?" data-confirm="Remove &quot;<?= h($p['caption']) ?>&quot; from the public gallery? This cannot be undone.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <button type="submit" class="btn-outline btn-mini adm-btn-warn"><i class="fas fa-trash-can" aria-hidden="true"></i> Delete</button>
          </form>
        </footer>
      </article>
      <?php endforeach; ?>
    </div>
    <div class="adm-empty" id="gallery-filter-empty" hidden>
      <span class="adm-empty-icon"><i class="fas fa-filter-circle-xmark" aria-hidden="true"></i></span>
      <strong>No matching photos</strong>
      <p>Try selecting another category or clearing your search keyword.</p>
      <div class="adm-empty-actions">
        <button type="button" class="btn-outline" id="gallery-filter-reset"><i class="fas fa-rotate-left" aria-hidden="true"></i> Reset filters</button>
      </div>
    </div>
    <?php endif; ?>
  </section>

  <div id="gallery-upload-modal" class="adm-modal<?= $openUploadModal ? ' is-open' : '' ?>" role="dialog" aria-modal="true" aria-labelledby="gallery-upload-title"<?= $openUploadModal ? '' : ' hidden' ?>>
    <a href="gallery.php" class="adm-modal-backdrop" tabindex="-1" aria-hidden="true" data-modal-close></a>
    <div class="adm-modal-card adm-upload-modal-card">
      <header class="adm-modal-head">
        <div class="adm-modal-title-group">
          <span class="adm-modal-icon"><i class="fas fa-cloud-arrow-up" aria-hidden="true"></i></span>
          <div>
            <h2 id="gallery-upload-title">Upload a photo</h2>
            <p class="adm-modal-sub">Add a high-resolution image to the public gallery.</p>
          </div>
        </div>
        <a href="gallery.php" class="adm-modal-close" data-modal-close aria-label="Close upload dialog"><i class="fas fa-xmark" aria-hidden="true"></i></a>
      </header>
      <div class="adm-modal-body">
        <?php if ($errors !== []): ?><div class="alert alert-error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span>Please fix the highlighted fields before uploading.</span></div><?php endif; ?>
        <form method="POST" action="gallery.php" enctype="multipart/form-data" class="adm-upload-fields" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="upload">
          <input type="hidden" name="MAX_FILE_SIZE" value="<?= UPLOAD_MAX_BYTES ?>">
          <div class="adm-field<?= isset($errors['photo']) ? ' has-error' : '' ?>">
            <label for="photo"><i class="fas fa-image" aria-hidden="true"></i> Photo <span class="adm-muted">(JPG, PNG or WEBP, up to 5 MB)</span></label>
            <div class="adm-dropzone" data-dropzone="photo">
              <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required class="adm-dropzone-input" data-preview="gallery-preview" data-preview-meta="gallery-preview-meta" data-preview-clear="gallery-preview-clear"<?= isset($errors['photo']) ? ' aria-invalid="true" aria-describedby="err-photo"' : '' ?>>
              <div class="adm-preview-frame adm-gallery-preview-frame">
                <img id="gallery-preview" class="adm-photo-preview" alt="Preview" hidden>
                <span class="adm-preview-placeholder" aria-hidden="true">
                  <span class="adm-dropzone-icon"><i class="fas fa-cloud-arrow-up"></i></span>
                  <strong>Drop photo here or click to browse</strong>
                  <span class="adm-dropzone-sub">Landscape 3:2 photos look best · Max 5 MB</span>
                </span>
                <button type="button" id="gallery-preview-clear" class="adm-preview-clear" hidden aria-label="Remove selected image">
                  <i class="fas fa-rotate-left" aria-hidden="true"></i> Change
                </button>
              </div>
            </div>
            <div class="adm-file-meta-bar">
              <i class="fas fa-file-image" aria-hidden="true"></i>
              <p class="adm-file-meta" id="gallery-preview-meta" data-default-text="No file selected yet.">No file selected yet.</p>
            </div>
            <?php if (isset($errors['photo'])): ?><p class="adm-field-error" id="err-photo"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> <?= h($errors['photo']) ?></p><?php endif; ?>
          </div>
          <div class="adm-upload-stack">
            <div class="adm-field<?= isset($errors['caption']) ? ' has-error' : '' ?>">
              <label for="caption"><i class="fas fa-heading" aria-hidden="true"></i> Caption</label>
              <div class="adm-input-icon">
                <i class="fas fa-pen-nib" aria-hidden="true"></i>
                <input id="caption" name="caption" maxlength="120" required value="<?= h($old['caption']) ?>" placeholder="e.g. Sunrise View"<?= isset($errors['caption']) ? ' aria-invalid="true" aria-describedby="err-caption"' : '' ?>>
              </div>
              <?php if (isset($errors['caption'])): ?><p class="adm-field-error" id="err-caption"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> <?= h($errors['caption']) ?></p><?php endif; ?>
            </div>
            <div class="adm-field<?= isset($errors['subtitle']) ? ' has-error' : '' ?>">
              <label for="subtitle"><i class="fas fa-align-left" aria-hidden="true"></i> Subtitle <span class="adm-muted">(optional)</span></label>
              <div class="adm-input-icon">
                <i class="fas fa-quote-left" aria-hidden="true"></i>
                <input id="subtitle" name="subtitle" maxlength="160" value="<?= h($old['subtitle']) ?>" placeholder="e.g. Golden hour from the ridge"<?= isset($errors['subtitle']) ? ' aria-invalid="true" aria-describedby="err-subtitle"' : '' ?>>
              </div>
              <?php if (isset($errors['subtitle'])): ?><p class="adm-field-error" id="err-subtitle"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> <?= h($errors['subtitle']) ?></p><?php endif; ?>
            </div>
            <div class="adm-field<?= isset($errors['category']) ? ' has-error' : '' ?>">
              <label for="category"><i class="fas fa-tags" aria-hidden="true"></i> Category</label>
              <div class="adm-input-icon">
                <i id="gallery-category-icon" class="fas <?= h($selectedCategoryIcon) ?>" aria-hidden="true"></i>
                <select id="category" name="category"<?= isset($errors['category']) ? ' aria-invalid="true" aria-describedby="err-category"' : '' ?>>
                  <?php foreach (GALLERY_CATEGORIES as $key => $label): ?>
                  <option value="<?= h($key) ?>" data-icon="<?= h($categoryIcons[$key] ?? 'fa-tag') ?>"<?= $old['category'] === $key ? ' selected' : '' ?>><?= h($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <?php if (isset($errors['category'])): ?><p class="adm-field-error" id="err-category"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> <?= h($errors['category']) ?></p><?php endif; ?>
            </div>
            <div class="adm-modal-foot">
              <span class="adm-modal-hint"><i class="fas fa-globe" aria-hidden="true"></i> Shown immediately on the public gallery</span>
              <div class="adm-modal-actions">
                <a href="gallery.php" class="btn-outline" data-modal-close><i class="fas fa-xmark" aria-hidden="true"></i> Cancel</a>
                <button type="submit" class="btn-solid"><i class="fas fa-cloud-arrow-up" aria-hidden="true"></i> Upload photo</button>
              </div>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div id="gallery-lightbox-modal" class="adm-modal adm-lightbox-modal" role="dialog" aria-modal="true" aria-labelledby="gallery-lightbox-caption" hidden>
    <div class="adm-modal-backdrop" data-modal-close></div>
    <div class="adm-modal-card adm-lightbox-card">
      <button type="button" class="adm-modal-close adm-lightbox-close" data-modal-close aria-label="Close photo preview"><i class="fas fa-xmark" aria-hidden="true"></i></button>
      <div class="adm-lightbox-media">
        <img id="gallery-lightbox-img" src="" alt="">
      </div>
      <div class="adm-lightbox-info">
        <span class="pill pill-info" id="gallery-lightbox-category"><i class="fas fa-tag" aria-hidden="true"></i> <span></span></span>
        <h3 id="gallery-lightbox-caption"></h3>
        <p id="gallery-lightbox-subtitle" hidden></p>
      </div>
    </div>
  </div>

  <div id="adm-confirm-modal" class="adm-modal adm-confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="adm-confirm-title" aria-describedby="adm-confirm-message" hidden>
    <div class="adm-modal-backdrop" data-modal-close></div>
    <div class="adm-modal-card adm-confirm-card">
      <span class="adm-confirm-icon"><i class="fas fa-trash-can" aria-hidden="true"></i></span>
      <h2 id="adm-confirm-title">Delete this photo?</h2>
      <p id="adm-confirm-message">This photo will be removed from the public gallery.</p>
      <div class="adm-confirm-actions">
        <button type="button" class="btn-outline" data-modal-close><i class="fas fa-xmark" aria-hidden="true"></i> Cancel</button>
        <button type="button" class="btn-solid adm-btn-danger" id="adm-confirm-accept"><i class="fas fa-trash-can" aria-hidden="true"></i> Delete photo</button>
      </div>
    </div>
  </div>
</div>
<?php admin_page_end();
