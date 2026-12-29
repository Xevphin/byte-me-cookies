<?php
require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$page_title = "Promo Banners";
$page_subtitle = "Banners on the Home page are information only";
$topbar_action_html = '<button type="button" class="btn-topbar-primary" onclick="startNewBanner()">+ New Banner</button>';

if (empty($_SESSION['banner_csrf'])) {
    $_SESSION['banner_csrf'] = bin2hex(random_bytes(32));
}

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function format_banner_date($dateStr) {
    if (!$dateStr) {
        return '—';
    }
    $dt = DateTime::createFromFormat('Y-m-d', (string)$dateStr);
    return $dt ? $dt->format('j M Y') : esc($dateStr);
}

function banner_status_info(array $banner): array {
    $today = date('Y-m-d');
    $start = $banner['start_date'] ?? null;
    $end = $banner['end_date'] ?? null;
    $isActive = (int)($banner['is_active'] ?? 1);

    if ($end && $end < $today) {
        return ['label' => 'Expired', 'class' => 'is-expired'];
    }
    if (!$isActive) {
        return ['label' => 'Expired', 'class' => 'is-expired'];
    }
    if ($start && $start > $today) {
        return ['label' => 'Scheduled', 'class' => 'is-scheduled'];
    }
    return ['label' => 'Active', 'class' => 'is-active'];
}

// Ensure start_date and end_date columns exist on BANNER (safe one-time migration)
try {
    $colCheck = $conn->query("SHOW COLUMNS FROM `BANNER` LIKE 'start_date'");
    if ($colCheck && $colCheck->num_rows === 0) {
        $conn->query("ALTER TABLE `BANNER` ADD COLUMN `start_date` DATE DEFAULT NULL, ADD COLUMN `end_date` DATE DEFAULT NULL");
    }
} catch (mysqli_sql_exception $e) {
    error_log('BANNER date column check failed: ' . $e->getMessage());
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['banner_csrf'], $_POST['csrf'] ?? '')) {
        http_response_code(403);
        exit('Invalid request.');
    }

    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['banner_id'] ?? 0);
    $newFile = null;

    try {
        if ($action === 'delete') {
            $stmt = $conn->prepare("DELETE FROM `BANNER` WHERE banner_id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $_SESSION['banner_message'] = "Banner deleted successfully.";

        } elseif ($action === 'toggle') {
            $stmt = $conn->prepare("UPDATE `BANNER` SET is_active = 1 - is_active WHERE banner_id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $_SESSION['banner_message'] = "Banner status updated.";

        } elseif ($action === 'add' || $action === 'edit') {
            $title = trim($_POST['title'] ?? '');
            $subtitle = trim($_POST['subtitle'] ?? '');
            $start_date = trim($_POST['start_date'] ?? '');
            $end_date = trim($_POST['end_date'] ?? '');

            if ($title === '' || mb_strlen($title) > 120 || mb_strlen($subtitle) > 255) {
                throw new RuntimeException('Please enter a valid banner title (max 120 characters) and short text.');
            }

            if ($start_date === '' || $end_date === '') {
                throw new RuntimeException('Please select both a start date and an end date.');
            }

            $startObj = DateTime::createFromFormat('Y-m-d', $start_date);
            $endObj = DateTime::createFromFormat('Y-m-d', $end_date);
            if (!$startObj || $startObj->format('Y-m-d') !== $start_date || !$endObj || $endObj->format('Y-m-d') !== $end_date) {
                throw new RuntimeException('Please enter valid start and end dates.');
            }
            if ($end_date < $start_date) {
                throw new RuntimeException('End date cannot be earlier than start date.');
            }

            $image = 'assets/images/three-cookies.png';
            $is_active = 1;
            $display_order = 1;

            if ($action === 'edit') {
                $stmt = $conn->prepare("SELECT image_path, is_active, display_order FROM `BANNER` WHERE banner_id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $existing = $stmt->get_result()->fetch_assoc();

                if (!$existing) {
                    throw new RuntimeException('Banner not found.');
                }

                $image = $existing['image_path'];
                $is_active = (int)$existing['is_active'];
                $display_order = (int)$existing['display_order'];
            } else {
                $maxRes = $conn->query("SELECT COALESCE(MAX(display_order), 0) + 1 AS next_order FROM `BANNER`");
                if ($maxRes && $row = $maxRes->fetch_assoc()) {
                    $display_order = (int)$row['next_order'];
                }
            }

            // Optional image upload (max 2 MB)
            if (isset($_FILES['banner_image']) && $_FILES['banner_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['banner_image'];

                if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
                    throw new RuntimeException('Image upload failed. Maximum size is 2 MB.');
                }

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                $info = @getimagesize($file['tmp_name']);
                $mime = $info['mime'] ?? '';
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $actualMime = $finfo->file($file['tmp_name']);

                if (!isset($allowed[$mime]) || $mime !== $actualMime) {
                    throw new RuntimeException('Only JPG, PNG, and WEBP images are allowed.');
                }

                $folder = __DIR__ . '/../assets/images/banners/';
                if (!is_dir($folder)) {
                    mkdir($folder, 0755, true);
                }

                $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                if (!move_uploaded_file($file['tmp_name'], $folder . $filename)) {
                    throw new RuntimeException('Unable to upload banner image.');
                }

                $newFile = $folder . $filename;
                $image = 'assets/images/banners/' . $filename;
            }

            if ($action === 'add') {
                $stmt = $conn->prepare(
                    "INSERT INTO `BANNER` (title, subtitle, image_path, is_active, display_order, start_date, end_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->bind_param("sssiiss", $title, $subtitle, $image, $is_active, $display_order, $start_date, $end_date);
                $stmt->execute();
                $_SESSION['banner_message'] = "Banner saved successfully.";
            } else {
                $stmt = $conn->prepare(
                    "UPDATE `BANNER`
                     SET title = ?, subtitle = ?, image_path = ?, is_active = ?, display_order = ?, start_date = ?, end_date = ?
                     WHERE banner_id = ?"
                );
                $stmt->bind_param("sssiissi", $title, $subtitle, $image, $is_active, $display_order, $start_date, $end_date, $id);
                $stmt->execute();
                $_SESSION['banner_message'] = "Banner updated successfully.";
            }

            $newFile = null;
        } else {
            throw new RuntimeException('Invalid action.');
        }

    } catch (mysqli_sql_exception $e) {
        if ($newFile && is_file($newFile)) {
            unlink($newFile);
        }
        error_log($e->getMessage());
        $_SESSION['banner_error'] = 'Database operation failed.';
    } catch (RuntimeException $e) {
        if ($newFile && is_file($newFile)) {
            unlink($newFile);
        }
        $_SESSION['banner_error'] = $e->getMessage();
    }

    header('Location: banners.php');
    exit;
}

// Fetch all banners
$banners = $conn->query(
    "SELECT * FROM `BANNER` ORDER BY display_order ASC, banner_id ASC"
)->fetch_all(MYSQLI_ASSOC);

// Fetch banner being edited (if any)
$edit_banner = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM `BANNER` WHERE banner_id = ?");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $edit_banner = $stmt->get_result()->fetch_assoc();
}

$default_start = $edit_banner['start_date'] ?? date('Y-m-d');
$default_end = $edit_banner['end_date'] ?? date('Y-m-d', strtotime('+14 days'));

include __DIR__ . '/../includes/admin_head.php';
?>

<!-- Informational Banner (BR-08) -->
<div class="banners-info-bar" role="note">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
    </svg>
    <span>Promotions are informational only. Cookie menu prices remain unchanged and checkout totals are not affected (BR-08).</span>
</div>

<?php if (isset($_SESSION['banner_message'])): ?>
    <div class="banners-flash"><?= esc($_SESSION['banner_message']) ?></div>
    <?php unset($_SESSION['banner_message']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['banner_error'])): ?>
    <div class="banners-flash is-error"><?= esc($_SESSION['banner_error']) ?></div>
    <?php unset($_SESSION['banner_error']); ?>
<?php endif; ?>

<section class="banners-split">
    <!-- Left: Promo Banners Table -->
    <div class="admin-table-wrap">
        <table class="admin-table banners-table">
            <thead>
                <tr>
                    <th>Preview</th>
                    <th>Title</th>
                    <th>Start</th>
                    <th>End</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($banners)): ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding:32px; color:#7A6258;">
                            No promotional banners yet. Click "+ New Banner" to add one.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($banners as $idx => $banner): ?>
                        <?php
                            $status = banner_status_info($banner);
                            $isEditingRow = $edit_banner && ((int)$edit_banner['banner_id'] === (int)$banner['banner_id']);
                            $isCustomBanner = strpos((string)$banner['image_path'], 'assets/images/banners/') === 0;
                        ?>
                        <tr class="<?= $isEditingRow ? 'is-editing' : '' ?>">
                            <td>
                                <?php if ($isCustomBanner): ?>
                                    <img class="banner-preview-full"
                                         src="/byte-me-cookies/<?= esc($banner['image_path']) ?>"
                                         alt="<?= esc($banner['title']) ?>">
                                <?php else: ?>
                                    <div class="banner-preview-card theme-<?= $idx % 4 ?>">
                                        <span class="banner-preview-label"><?= esc($banner['title']) ?></span>
                                        <img class="banner-preview-img"
                                             src="/byte-me-cookies/<?= esc($banner['image_path']) ?>"
                                             alt="<?= esc($banner['title']) ?>">
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="banner-title-cell"><?= esc($banner['title']) ?></td>
                            <td class="banner-date-cell"><?= format_banner_date($banner['start_date'] ?? null) ?></td>
                            <td class="banner-date-cell"><?= format_banner_date($banner['end_date'] ?? null) ?></td>
                            <td>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf" value="<?= esc($_SESSION['banner_csrf']) ?>">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="banner_id" value="<?= (int)$banner['banner_id'] ?>">
                                    <button type="submit"
                                            class="banner-status-pill <?= esc($status['class']) ?>"
                                            title="Click to toggle active/inactive">
                                        <span class="banner-status-dot" aria-hidden="true"></span>
                                        <span><?= esc($status['label']) ?></span>
                                    </button>
                                </form>
                            </td>
                            <td>
                                <div class="banner-icon-actions">
                                    <a href="banners.php?edit=<?= (int)$banner['banner_id'] ?>"
                                       class="banner-icon-btn edit"
                                       title="Edit banner"
                                       aria-label="Edit <?= esc($banner['title']) ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/>
                                        </svg>
                                    </a>
                                    <button type="button"
                                            class="banner-icon-btn delete"
                                            title="Delete banner"
                                            aria-label="Delete <?= esc($banner['title']) ?>"
                                            onclick='openDeleteBannerModal(<?= (int)$banner['banner_id'] ?>, <?= json_encode($banner['title'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/>
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
            </div>
</section>

<!-- Centered Blocking Modal: New / Edit Banner -->
<div class="banner-modal-backdrop <?= $edit_banner ? 'is-open' : '' ?>"
     id="bannerModal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="bannerModalTitle">
    <aside class="banner-editor-card" id="bannerEditor">
        <div class="banner-editor-head">
            <h2 class="banner-editor-title" id="bannerModalTitle"><?= $edit_banner ? 'Edit banner' : 'New banner' ?></h2>
            <?php if ($edit_banner): ?>
                <a href="banners.php" class="banner-modal-close" aria-label="Close modal">&times;</a>
            <?php else: ?>
                <button type="button" class="banner-modal-close" onclick="closeBannerModal()" aria-label="Close modal">&times;</button>
            <?php endif; ?>
        </div>

        <form method="POST" enctype="multipart/form-data" id="bannerEditorForm">
            <input type="hidden" name="csrf" value="<?= esc($_SESSION['banner_csrf']) ?>">
            <input type="hidden" name="action" value="<?= $edit_banner ? 'edit' : 'add' ?>">
            <input type="hidden" name="banner_id" value="<?= (int)($edit_banner['banner_id'] ?? 0) ?>">

            <label for="bannerImage" class="banner-dropzone" id="bannerDropzone">
                <input type="file"
                       id="bannerImage"
                       name="banner_image"
                       accept="image/jpeg,image/png,image/webp"
                       hidden
                       onchange="previewBannerUpload(event)">

                <img id="bannerPreviewImg"
                     class="banner-dropzone-preview"
                     src="<?= $edit_banner ? '/byte-me-cookies/' . esc($edit_banner['image_path']) : '' ?>"
                     alt="Banner preview"
                     <?= $edit_banner ? '' : 'hidden' ?>>

                <div id="bannerDropzonePrompt" <?= $edit_banner ? 'hidden' : '' ?>>
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#692536" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-bottom:4px;">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
                    </svg>
                    <div class="banner-dropzone-title">Upload banner image</div>
                    <div class="banner-dropzone-hint">JPG or PNG, max 2 MB, 1200 &times; 400 px</div>
                </div>

                <span id="bannerChangeHint" class="banner-dropzone-hint" <?= $edit_banner ? '' : 'hidden' ?>>
                    Click to replace image (JPG/PNG, max 2 MB)
                </span>
            </label>

            <div class="banner-form-group">
                <label class="banner-form-label" for="bannerTitle">
                    Banner title <span class="banner-req">*</span>
                </label>
                <input class="banner-form-input"
                       id="bannerTitle"
                       name="title"
                       type="text"
                       maxlength="120"
                       required
                       placeholder="Limited-edition: Pandan Gula Melaka"
                       value="<?= esc($edit_banner['title'] ?? '') ?>">
            </div>

            <div class="banner-form-group">
                <label class="banner-form-label" for="bannerSubtitle">Short text</label>
                <textarea class="banner-form-input banner-form-textarea"
                          id="bannerSubtitle"
                          name="subtitle"
                          maxlength="255"
                          rows="2"
                          placeholder="Our local favourite returns for two weeks only."><?= esc($edit_banner['subtitle'] ?? '') ?></textarea>
            </div>

            <div class="banner-date-row">
                <div>
                    <label class="banner-form-label" for="bannerStartDate">
                        Start date <span class="banner-req">*</span>
                    </label>
                    <input class="banner-form-input"
                           id="bannerStartDate"
                           name="start_date"
                           type="date"
                           required
                           value="<?= esc($default_start) ?>">
                </div>
                <div>
                    <label class="banner-form-label" for="bannerEndDate">
                        End date <span class="banner-req">*</span>
                    </label>
                    <input class="banner-form-input"
                           id="bannerEndDate"
                           name="end_date"
                           type="date"
                           required
                           value="<?= esc($default_end) ?>">
                </div>
            </div>
                <div class="banner-editor-actions">
                <?php if ($edit_banner): ?>
                    <a href="banners.php" class="btn-banner-cancel">Cancel</a>
                <?php else: ?>
                    <button type="button" class="btn-banner-cancel" onclick="closeBannerModal()">Cancel</button>
                <?php endif; ?>
                <button type="submit" id="saveBannerBtn" class="btn-banner-save">
                    <?= $edit_banner ? 'Update Banner' : 'Save Banner' ?>
                </button>
            </div>
        </form>
    </aside>
</div>

<!-- Delete Banner Confirmation Modal -->
<div class="warn-modal-backdrop" id="deleteBannerModal" role="dialog" aria-modal="true" aria-labelledby="deleteBannerTitle">
    <div class="warn-modal-card">
        <div class="warn-modal-icon" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
        </div>
        <div>
            <h3 class="warn-modal-title" id="deleteBannerTitle">Delete this banner?</h3>
            <p class="warn-modal-text" id="deleteBannerText">This promotional banner will be permanently removed from the storefront.</p>
            <form method="POST" class="warn-modal-actions">
                <input type="hidden" name="csrf" value="<?= esc($_SESSION['banner_csrf']) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="banner_id" id="deleteBannerId" value="0">
                <button type="button" class="btn-warn-cancel" onclick="closeDeleteBannerModal()">Cancel</button>
                <button type="submit" class="btn-warn-danger">Delete Banner</button>
            </form>
        </div>
    </div>
</div>

<script>
function startNewBanner() {
    if (new URLSearchParams(window.location.search).has('edit')) {
        window.location.href = 'banners.php?add=1';
        return;
    }
    resetBannerForm();
    document.getElementById('bannerModal').classList.add('is-open');
    document.getElementById('bannerTitle').focus();
}

function closeBannerModal() {
    if (new URLSearchParams(window.location.search).has('edit')) {
        window.location.href = 'banners.php';
        return;
    }
    document.getElementById('bannerModal').classList.remove('is-open');
    resetBannerForm();
}

document.getElementById('bannerModal').addEventListener('click', function (e) {
    if (e.target === this) {
        closeBannerModal();
    }
});

if (new URLSearchParams(window.location.search).has('add')) {
    startNewBanner();
}

function resetBannerForm() {
    const form = document.getElementById('bannerEditorForm');
    form.reset();
    const preview = document.getElementById('bannerPreviewImg');
    const prompt = document.getElementById('bannerDropzonePrompt');
    const hint = document.getElementById('bannerChangeHint');
    preview.hidden = true;
    preview.src = '';
    prompt.hidden = false;
    hint.hidden = true;
}

function previewBannerUpload(event) {
    const file = event.target.files[0];
    if (!file) return;
    const preview = document.getElementById('bannerPreviewImg');
    const prompt = document.getElementById('bannerDropzonePrompt');
    const hint = document.getElementById('bannerChangeHint');
    const url = URL.createObjectURL(file);
    preview.onload = () => URL.revokeObjectURL(url);
    preview.src = url;
    preview.hidden = false;
    prompt.hidden = true;
    hint.hidden = false;
}

function openDeleteBannerModal(id, title) {
    document.getElementById('deleteBannerId').value = id;
    document.getElementById('deleteBannerText').textContent =
        'Are you sure you want to permanently delete "' + title + '"? It will be removed from the storefront.';
    document.getElementById('deleteBannerModal').classList.add('is-open');
}

function closeDeleteBannerModal() {
    document.getElementById('deleteBannerModal').classList.remove('is-open');
}

document.getElementById('deleteBannerModal').addEventListener('click', function (e) {
    if (e.target === this) {
        closeDeleteBannerModal();
    }
});

const bannerFormEl = document.getElementById('bannerEditorForm');
const saveBannerBtn = document.getElementById('saveBannerBtn');
if (bannerFormEl && saveBannerBtn) {
    const defaultLabel = saveBannerBtn.textContent.trim();
    bannerFormEl.addEventListener('submit', function (e) {
        if (saveBannerBtn.disabled) {
            e.preventDefault();
            return;
        }
        saveBannerBtn.disabled = true;
        saveBannerBtn.classList.add('is-loading');
        saveBannerBtn.innerHTML = '<span class="btn-spinner" aria-hidden="true"></span> Saving...';
    });
    window.addEventListener('pageshow', function () {
        saveBannerBtn.disabled = false;
        saveBannerBtn.classList.remove('is-loading');
        saveBannerBtn.textContent = defaultLabel;
    });
}
</script>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>
