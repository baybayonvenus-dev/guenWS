<?php
declare(strict_types=1);

require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/uploads.php';

$admin = require_admin();

if (post_too_large()) {
    flash('error', 'Image is larger than 5 MB.');
    redirect('accommodations.php');
}

$errors = [];
$feeErrors = [];
$form = null;
$feeForm = null;
$editId = null;
$openAccommodationModal = false;
$openFeesModal = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'fees') {
        $adultRaw = trim((string) ($_POST['entrance_adult'] ?? ''));
        $kidRaw = trim((string) ($_POST['entrance_kid'] ?? ''));
        $adult = filter_var($adultRaw, FILTER_VALIDATE_FLOAT);
        $kid = filter_var($kidRaw, FILTER_VALIDATE_FLOAT);
        $feeForm = [
            'entrance_adult' => $adultRaw,
            'entrance_kid' => $kidRaw,
        ];
        if ($adult === false || $adult < 0 || $adult > 10000) {
            $feeErrors['entrance_adult'] = 'Entrance fees must be between ₱0 and ₱10,000.';
        }
        if ($kid === false || $kid < 0 || $kid > 10000) {
            $feeErrors['entrance_kid'] = 'Entrance fees must be between ₱0 and ₱10,000.';
        }
        if ($feeErrors === []) {
            save_entrance_fees((float) $adult, (float) $kid);
            flash('success', 'Entrance fees updated.');
            redirect('accommodations.php');
        }
        $openFeesModal = true;
    } elseif ($action === 'save') {
        $editId = ($_POST['id'] ?? '') !== '' ? (int) $_POST['id'] : null;
        $existing = $editId !== null ? find_unit($editId) : null;
        if ($editId !== null && $existing === null) {
            flash('error', 'Accommodation not found.');
            redirect('accommodations.php');
        }
        $type = (string) ($_POST['type'] ?? '');
        $form = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'type' => $type,
            'rate' => trim((string) ($_POST['rate'] ?? '')),
            'rate_basis' => $type === 'cottage' ? 'day' : 'night',
            'capacity' => trim((string) ($_POST['capacity'] ?? '')),
            'description' => mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 1000),
            'amenities' => mb_substr(trim((string) ($_POST['amenities'] ?? '')), 0, 1000),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'photo' => $existing['photo'] ?? null,
        ];
        $errors = unit_errors($form);
        $file = $_FILES['photo'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        $newPhoto = null;
        if ($errors === [] && (int) $file['error'] !== UPLOAD_ERR_NO_FILE) {
            $stored = store_image($file, 'units');
            if (isset($stored['error'])) {
                $errors['photo'] = $stored['error'];
            } else {
                $newPhoto = $stored['path'];
            }
        }
        if ($errors === []) {
            if ($newPhoto !== null) {
                delete_uploaded_file($form['photo']);
                $form['photo'] = $newPhoto;
            }
            save_unit($form, $editId);
            flash('success', ($editId === null ? 'Added ' : 'Saved ') . $form['name'] . '.');
            redirect('accommodations.php');
        }
        $openAccommodationModal = true;
    } elseif ($action === 'delete') {
        $rawId = $_POST['id'] ?? '';
        $deleteId = is_int($rawId) || (is_string($rawId) && preg_match('/^\d+$/', trim($rawId)) === 1)
            ? (int) trim((string) $rawId)
            : 0;
        $deleteError = delete_unit($deleteId);
        flash($deleteError !== null ? 'error' : 'success', $deleteError ?? 'Accommodation deleted.');
        redirect('accommodations.php');
    }
} else {
    if (isset($_GET['edit'])) {
        $editId = (int) $_GET['edit'];
        $form = find_unit($editId);
        if ($form === null) {
            flash('error', 'Accommodation not found.');
            redirect('accommodations.php');
        }
        $openAccommodationModal = true;
    } elseif (($_GET['add'] ?? '') === '1') {
        $openAccommodationModal = true;
    } elseif (($_GET['fees'] ?? '') === '1') {
        $openFeesModal = true;
    }
}

$form = $form ?? ['name' => '', 'type' => 'room', 'rate' => '', 'capacity' => '', 'description' => '', 'amenities' => '', 'is_active' => 1, 'photo' => null];
$units = all_units();
$fees = entrance_fees();
$feeValues = $feeForm ?? ['entrance_adult' => (string) $fees['entrance_adult'], 'entrance_kid' => (string) $fees['entrance_kid']];
$unitCount = count($units);
$activeCount = count(array_filter($units, static fn(array $u): bool => (int) $u['is_active'] === 1));
$hiddenCount = $unitCount - $activeCount;
$hasSavedPhoto = !empty($form['photo']);
$accomModalStale = $editId !== null || $errors !== [];
$feesModalStale = $feeErrors !== [];

/** Field error line under an admin input. */
function admin_field_error(array $errors, string $key): void
{
    if (isset($errors[$key])) {
        echo '<p class="adm-field-error" id="err-' . h($key) . '"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> ' . h($errors[$key]) . '</p>';
    }
}

/** Accessible error attributes linking a form control to its error text. */
function admin_field_attrs(array $errors, string ...$keys): string
{
    $ids = [];
    foreach ($keys as $key) {
        if (isset($errors[$key])) {
            $ids[] = 'err-' . $key;
        }
    }
    if ($ids === []) {
        return '';
    }
    return ' aria-invalid="true" aria-describedby="' . h(implode(' ', $ids)) . '"';
}

$headActions = '<div class="adm-head-actions">'
    . '<a class="btn-outline" href="accommodations.php?fees=1" data-modal-open="entrance-fees-modal"><i class="fas fa-ticket" aria-hidden="true"></i> Entrance fees</a>'
    . '<a class="btn-solid" href="accommodations.php?add=1" data-modal-open="accommodation-modal"><i class="fas fa-plus" aria-hidden="true"></i> Add accommodation</a>'
    . '</div>';

admin_page_start('Accommodations', 'accommodations', $admin);
admin_page_head('fa-house-chimney', 'Accommodations', 'Rates, capacity, photos and availability', $headActions);
?>
<div class="adm-accom">
  <section class="panel-card">
    <header class="panel-head">
      <h2><i class="fas fa-bed" aria-hidden="true"></i> Rooms and cottages</h2>
      <div class="adm-panel-actions">
        <?php if ($unitCount > 0): ?>
        <span class="pill pill-success adm-count-tabular"><i class="fas fa-eye" aria-hidden="true"></i> <?= $activeCount ?> active</span>
        <?php if ($hiddenCount > 0): ?>
        <span class="pill pill-neutral adm-count-tabular"><i class="fas fa-eye-slash" aria-hidden="true"></i> <?= $hiddenCount ?> hidden</span>
        <?php endif; ?>
        <?php endif; ?>
        <span class="pill pill-info adm-count-tabular"><?= $unitCount ?> total</span>
      </div>
    </header>
    <?php if ($units === []): ?>
      <?php admin_empty(
          'fa-house-chimney',
          'No accommodations yet.',
          'Add your first room or cottage to accept guest reservations.',
          '<a class="btn-solid" href="accommodations.php?add=1" data-modal-open="accommodation-modal"><i class="fas fa-plus" aria-hidden="true"></i> Add accommodation</a>'
      ); ?>
    <?php else: ?>
    <div class="table-wrap">
      <table class="data-table adm-accom-table">
        <thead>
          <tr>
            <th>Accommodation</th>
            <th>Type</th>
            <th class="adm-num">Rate</th>
            <th>Capacity</th>
            <th>Status</th>
            <th class="adm-num"><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($units as $u):
              $isEditing = $editId === (int) $u['id'];
              $isRoom = $u['type'] === 'room';
              $cap = (int) $u['capacity'];
              $desc = trim((string) ($u['description'] ?? '')); ?>
          <tr<?= $isEditing ? ' class="is-editing"' : '' ?>>
            <td>
              <div class="adm-unit-identity">
                <img class="adm-unit-thumb" src="../<?= h($u['photo'] ?: 'images/cottage4.webp') ?>" alt="" loading="lazy">
                <div class="adm-unit-copy">
                  <span class="adm-unit-name"><?= h($u['name']) ?></span>
                  <?php if ($desc !== ''): ?>
                  <span class="adm-unit-desc"><?= h(mb_strimwidth($desc, 0, 72, '…')) ?></span>
                  <?php endif; ?>
                </div>
              </div>
            </td>
            <td class="adm-nowrap">
              <span class="adm-type-tag <?= $isRoom ? 'is-room' : 'is-cottage' ?>">
                <i class="fas <?= $isRoom ? 'fa-bed' : 'fa-sun' ?>" aria-hidden="true"></i>
                <?= $isRoom ? 'Overnight room' : 'Day-use cottage' ?>
              </span>
            </td>
            <td class="adm-nowrap adm-num">
              <span class="adm-rate-cell">
                <strong class="adm-money adm-rate-amount"><?= h(money((float) $u['rate'])) ?></strong>
                <span class="adm-rate-basis">/ <?= h($u['rate_basis']) ?></span>
              </span>
            </td>
            <td class="adm-nowrap">
              <span class="adm-cap-cell adm-count-tabular">
                <i class="fas fa-users" aria-hidden="true"></i>
                <?= $cap ?> <?= $cap === 1 ? 'guest' : 'guests' ?>
              </span>
            </td>
            <td class="adm-nowrap">
              <?= (int) $u['is_active'] === 1
                  ? '<span class="pill pill-success"><i class="fas fa-eye" aria-hidden="true"></i> Active</span>'
                  : '<span class="pill pill-neutral"><i class="fas fa-eye-slash" aria-hidden="true"></i> Hidden</span>' ?>
            </td>
            <td class="adm-nowrap adm-num">
              <div class="adm-row-actions adm-edit-cell">
                <a class="btn-outline btn-mini" href="accommodations.php?edit=<?= (int) $u['id'] ?>"<?= $isEditing ? ' aria-current="true"' : '' ?> aria-label="Edit <?= h($u['name']) ?>"><i class="fas fa-pen" aria-hidden="true"></i> Edit</a>
                <form method="POST" action="accommodations.php" data-confirm-title="Delete this accommodation?" data-confirm="Remove &quot;<?= h($u['name']) ?>&quot; from your accommodations? This cannot be undone.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button type="submit" class="btn-outline btn-mini adm-btn-warn" aria-label="Delete <?= h($u['name']) ?>"><i class="fas fa-trash-can" aria-hidden="true"></i> Delete</button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>

  <div id="accommodation-modal" class="adm-modal<?= $openAccommodationModal ? ' is-open' : '' ?>" role="dialog" aria-modal="true" aria-labelledby="accommodation-modal-title" data-modal-clean-url="accommodations.php"<?= $accomModalStale ? ' data-modal-requires-navigation="1"' : '' ?><?= $openAccommodationModal ? '' : ' hidden' ?>>
    <a href="accommodations.php" class="adm-modal-backdrop" tabindex="-1" aria-hidden="true" data-modal-close></a>
    <div class="adm-modal-card adm-accom-modal-card">
      <header class="adm-modal-head">
        <div class="adm-modal-title-group">
          <span class="adm-modal-icon"><i class="fas <?= $editId !== null ? 'fa-pen' : 'fa-house-chimney' ?>" aria-hidden="true"></i></span>
          <div>
            <h2 id="accommodation-modal-title"><?= $editId !== null ? 'Edit ' . h((string) $form['name']) : 'Add accommodation' ?></h2>
            <p class="adm-modal-sub"><?= $editId !== null ? 'Update rates, guest capacity, amenities, and visibility.' : 'Create a room or cottage for guests to book online.' ?></p>
          </div>
        </div>
        <a href="accommodations.php" class="adm-modal-close" data-modal-close aria-label="Close accommodation dialog"><i class="fas fa-xmark" aria-hidden="true"></i></a>
      </header>
      <div class="adm-modal-body">
        <?php if ($errors !== []): ?><div class="alert alert-error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span>Please fix the highlighted fields.</span></div><?php endif; ?>
        <form method="POST" action="accommodations.php" enctype="multipart/form-data" class="adm-unit-form" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= $editId !== null ? $editId : '' ?>">
          <input type="hidden" name="MAX_FILE_SIZE" value="<?= UPLOAD_MAX_BYTES ?>">

          <div class="adm-accom-modal-fields">
            <div class="adm-accom-main-fields">
              <div class="adm-field<?= isset($errors['name']) ? ' has-error' : '' ?>">
                <label for="name"><i class="fas fa-heading" aria-hidden="true"></i> Name</label>
                <input id="name" name="name" maxlength="80" required value="<?= h((string) $form['name']) ?>" placeholder="e.g. Wooden Room 3"<?= admin_field_attrs($errors, 'name') ?>>
                <?php admin_field_error($errors, 'name'); ?>
              </div>

              <div class="adm-field<?= isset($errors['type']) || isset($errors['rate_basis']) ? ' has-error' : '' ?>">
                <label for="type"><i class="fas fa-tags" aria-hidden="true"></i> Type</label>
                <select id="type" name="type"<?= admin_field_attrs($errors, 'type', 'rate_basis') ?>>
                  <option value="room"<?= $form['type'] === 'room' ? ' selected' : '' ?>>Room (priced per night)</option>
                  <option value="cottage"<?= $form['type'] === 'cottage' ? ' selected' : '' ?>>Cottage (priced per day)</option>
                </select>
                <?php admin_field_error($errors, 'type'); admin_field_error($errors, 'rate_basis'); ?>
              </div>

              <div class="adm-accom-num-row">
                <div class="adm-field<?= isset($errors['rate']) ? ' has-error' : '' ?>">
                  <label for="rate"><i class="fas fa-tag" aria-hidden="true"></i> Rate (₱) <span class="adm-muted" id="accom-rate-basis-hint">/ <?= $form['type'] === 'cottage' ? 'day' : 'night' ?></span></label>
                  <input id="rate" name="rate" type="number" min="1" max="100000" step="0.01" required value="<?= h((string) $form['rate']) ?>"<?= admin_field_attrs($errors, 'rate') ?>>
                  <?php admin_field_error($errors, 'rate'); ?>
                </div>
                <div class="adm-field<?= isset($errors['capacity']) ? ' has-error' : '' ?>">
                  <label for="capacity"><i class="fas fa-users" aria-hidden="true"></i> Capacity (guests)</label>
                  <input id="capacity" name="capacity" type="number" min="1" max="50" required value="<?= h((string) $form['capacity']) ?>"<?= admin_field_attrs($errors, 'capacity') ?>>
                  <?php admin_field_error($errors, 'capacity'); ?>
                </div>
              </div>

              <div class="adm-field<?= isset($errors['description']) ? ' has-error' : '' ?>">
                <label for="description"><i class="fas fa-align-left" aria-hidden="true"></i> Description</label>
                <textarea id="description" name="description" maxlength="1000" placeholder="Short overview shown to guests..."<?= admin_field_attrs($errors, 'description') ?>><?= h((string) $form['description']) ?></textarea>
                <?php admin_field_error($errors, 'description'); ?>
              </div>

              <div class="adm-field<?= isset($errors['amenities']) ? ' has-error' : '' ?>">
                <label for="amenities"><i class="fas fa-list" aria-hidden="true"></i> Amenities <span class="adm-muted">(one per line)</span></label>
                <textarea id="amenities" name="amenities" maxlength="1000" placeholder="Air conditioning&#10;Private bath&#10;Mountain view"<?= admin_field_attrs($errors, 'amenities') ?>><?= h((string) $form['amenities']) ?></textarea>
                <?php admin_field_error($errors, 'amenities'); ?>
              </div>
            </div>

            <div class="adm-accom-side-fields">
              <div class="adm-field<?= isset($errors['photo']) ? ' has-error' : '' ?>">
                <label for="photo"><i class="fas fa-image" aria-hidden="true"></i> Photo <span class="adm-muted">(JPG, PNG or WEBP, up to 5 MB)</span></label>
                <div class="adm-dropzone" data-dropzone="photo">
                  <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="adm-dropzone-input" data-preview="photo-preview" data-preview-meta="photo-preview-meta" data-preview-clear="photo-preview-clear"<?= admin_field_attrs($errors, 'photo') ?>>
                  <div class="adm-preview-frame adm-gallery-preview-frame<?= $hasSavedPhoto ? ' has-preview' : '' ?>">
                    <img id="photo-preview" class="adm-photo-preview" alt="Photo preview"<?= $hasSavedPhoto ? ' src="../' . h((string) $form['photo']) . '"' : ' hidden' ?>>
                    <span class="adm-preview-placeholder" aria-hidden="true">
                      <span class="adm-dropzone-icon"><i class="fas fa-cloud-arrow-up"></i></span>
                      <strong>Drop photo here or click to browse</strong>
                      <span class="adm-dropzone-sub">Landscape 3:2 photos look best · Max 5 MB</span>
                    </span>
                    <button type="button" id="photo-preview-clear" class="adm-preview-clear" hidden aria-label="Remove selected image">
                      <i class="fas fa-rotate-left" aria-hidden="true"></i> Change
                    </button>
                  </div>
                </div>
                <div class="adm-file-meta-bar">
                  <i class="fas fa-file-image" aria-hidden="true"></i>
                  <p class="adm-file-meta" id="photo-preview-meta" data-default-text="<?= $hasSavedPhoto ? 'Current saved photo shown above.' : 'No file selected yet.' ?>"><?= $hasSavedPhoto ? 'Current saved photo shown above.' : 'No file selected yet.' ?></p>
                </div>
                <?php admin_field_error($errors, 'photo'); ?>
              </div>

              <label class="adm-checkbox adm-checkbox-card">
                <input type="checkbox" name="is_active" value="1"<?= (int) $form['is_active'] === 1 ? ' checked' : '' ?>>
                <span>Show to guests and accept bookings</span>
              </label>
            </div>
          </div>

          <div class="adm-modal-foot">
            <span class="adm-modal-hint"><i class="fas fa-circle-info" aria-hidden="true"></i> <?= $editId !== null ? 'Updates apply to the public booking page immediately.' : 'Rooms are priced per night; cottages are priced per day.' ?></span>
            <div class="adm-modal-actions">
              <a href="accommodations.php" class="btn-outline" data-modal-close><i class="fas fa-xmark" aria-hidden="true"></i> Cancel</a>
              <button type="submit" class="btn-solid"><i class="fas fa-floppy-disk" aria-hidden="true"></i> <?= $editId !== null ? 'Save changes' : 'Add accommodation' ?></button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div id="entrance-fees-modal" class="adm-modal<?= $openFeesModal ? ' is-open' : '' ?>" role="dialog" aria-modal="true" aria-labelledby="entrance-fees-title" data-modal-clean-url="accommodations.php"<?= $feesModalStale ? ' data-modal-requires-navigation="1"' : '' ?><?= $openFeesModal ? '' : ' hidden' ?>>
    <a href="accommodations.php" class="adm-modal-backdrop" tabindex="-1" aria-hidden="true" data-modal-close></a>
    <div class="adm-modal-card adm-compact-modal-card">
      <header class="adm-modal-head">
        <div class="adm-modal-title-group">
          <span class="adm-modal-icon"><i class="fas fa-ticket" aria-hidden="true"></i></span>
          <div>
            <h2 id="entrance-fees-title">Entrance fees</h2>
            <p class="adm-modal-sub">Charged once per booking, per guest.</p>
          </div>
        </div>
        <a href="accommodations.php" class="adm-modal-close" data-modal-close aria-label="Close entrance fees dialog"><i class="fas fa-xmark" aria-hidden="true"></i></a>
      </header>
      <div class="adm-modal-body">
        <p class="adm-inset-note">Changes apply to new bookings only. Existing reservations keep their saved rates.</p>
        <?php if ($feeErrors !== []): ?><div class="alert alert-error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span>Entrance fees must be between ₱0 and ₱10,000.</span></div><?php endif; ?>
        <form method="POST" action="accommodations.php" class="adm-fees-form" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="fees">
          <div class="adm-form-grid">
            <div class="adm-field<?= isset($feeErrors['entrance_adult']) ? ' has-error' : '' ?>">
              <label for="entrance_adult"><i class="fas fa-user" aria-hidden="true"></i> Adult (₱)</label>
              <input id="entrance_adult" name="entrance_adult" type="number" min="0" max="10000" step="0.01" required value="<?= h($feeValues['entrance_adult']) ?>"<?= admin_field_attrs($feeErrors, 'entrance_adult') ?>>
              <?php admin_field_error($feeErrors, 'entrance_adult'); ?>
            </div>
            <div class="adm-field<?= isset($feeErrors['entrance_kid']) ? ' has-error' : '' ?>">
              <label for="entrance_kid"><i class="fas fa-child" aria-hidden="true"></i> Kid (₱)</label>
              <input id="entrance_kid" name="entrance_kid" type="number" min="0" max="10000" step="0.01" required value="<?= h($feeValues['entrance_kid']) ?>"<?= admin_field_attrs($feeErrors, 'entrance_kid') ?>>
              <?php admin_field_error($feeErrors, 'entrance_kid'); ?>
            </div>
          </div>
          <div class="adm-modal-foot">
            <span class="adm-modal-hint"><i class="fas fa-circle-info" aria-hidden="true"></i> Valid range: ₱0 to ₱10,000 per guest</span>
            <div class="adm-modal-actions">
              <a href="accommodations.php" class="btn-outline" data-modal-close><i class="fas fa-xmark" aria-hidden="true"></i> Cancel</a>
              <button type="submit" class="btn-solid"><i class="fas fa-floppy-disk" aria-hidden="true"></i> Save fees</button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div id="adm-confirm-modal" class="adm-modal adm-confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="adm-confirm-title" aria-describedby="adm-confirm-message" hidden>
    <div class="adm-modal-backdrop" data-modal-close></div>
    <div class="adm-modal-card adm-confirm-card">
      <span class="adm-confirm-icon"><i class="fas fa-trash-can" aria-hidden="true"></i></span>
      <h2 id="adm-confirm-title">Delete this accommodation?</h2>
      <p id="adm-confirm-message">This accommodation will be removed from your inventory.</p>
      <div class="adm-confirm-actions">
        <button type="button" class="btn-outline" data-modal-close><i class="fas fa-xmark" aria-hidden="true"></i> Cancel</button>
        <button type="button" class="btn-solid adm-btn-danger" id="adm-confirm-accept"><i class="fas fa-trash-can" aria-hidden="true"></i> Delete accommodation</button>
      </div>
    </div>
  </div>
</div>
<?php admin_page_end();
