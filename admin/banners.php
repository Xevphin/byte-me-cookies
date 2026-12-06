
<?php
require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$page_title = "Promo Banners";
$page_subtitle = "Manage promotional campaigns and storefront banners";

if (empty($_SESSION['banner_csrf'])) {
    $_SESSION['banner_csrf'] = bin2hex(random_bytes(32));
}

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Handle database operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['banner_csrf'],
        $_POST['csrf'] ?? ''
    )) {
        http_response_code(403);
        exit('Invalid request.');
    }

    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['banner_id'] ?? 0);
    $newFile = null;

    try {

        // Delete banner
        if ($action === 'delete') {

            $stmt = $conn->prepare(
                "DELETE FROM `BANNER` WHERE banner_id = ?"
            );

            $stmt->bind_param("i", $id);
            $stmt->execute();

            $_SESSION['banner_message'] =
                "Banner deleted successfully.";

        // Activate or deactivate banner
        } elseif ($action === 'toggle') {

            $stmt = $conn->prepare(
                "UPDATE `BANNER`
                 SET is_active = 1 - is_active
                 WHERE banner_id = ?"
            );

            $stmt->bind_param("i", $id);
            $stmt->execute();

            $_SESSION['banner_message'] =
                "Banner status updated successfully.";

        // Add or edit banner
        } elseif ($action === 'add' || $action === 'edit') {

            $title = trim($_POST['title'] ?? '');
            $subtitle = trim($_POST['subtitle'] ?? '');

            $display_order = filter_var(
                $_POST['display_order'] ?? '',
                FILTER_VALIDATE_INT
            );

            $is_active = isset($_POST['is_active']) ? 1 : 0;

            if (
                $title === '' ||
                mb_strlen($title) > 120 ||
                mb_strlen($subtitle) > 255 ||
                $display_order === false ||
                $display_order < 1 ||
                $display_order > 2147483647
            ) {
                throw new RuntimeException(
                    'Please enter valid banner details.'
                );
            }

            $image = 'assets/images/three-cookies.png';

            // Keep existing image during editing
            if ($action === 'edit') {

                $stmt = $conn->prepare(
                    "SELECT image_path
                     FROM `BANNER`
                     WHERE banner_id = ?"
                );

                $stmt->bind_param("i", $id);
                $stmt->execute();

                $existing = $stmt->get_result()->fetch_assoc();

                if (!$existing) {
                    throw new RuntimeException('Banner not found.');
                }

                $image = $existing['image_path'];
            }

            // Upload banner image
            if (
                isset($_FILES['banner_image']) &&
                $_FILES['banner_image']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                $file = $_FILES['banner_image'];

                if (
                    $file['error'] !== UPLOAD_ERR_OK ||
                    $file['size'] > 5 * 1024 * 1024
                ) {
                    throw new RuntimeException(
                        'Image upload failed. Maximum size is 5 MB.'
                    );
                }

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                $info = @getimagesize($file['tmp_name']);
                $mime = $info['mime'] ?? '';

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $actualMime = $finfo->file($file['tmp_name']);

                if (
                    !isset($allowed[$mime]) ||
                    $mime !== $actualMime
                ) {
                    throw new RuntimeException(
                        'Only JPG, PNG and WEBP images are allowed.'
                    );
                }

                $folder = __DIR__ . '/../assets/images/banners/';

                if (!is_dir($folder)) {
                    mkdir($folder, 0755, true);
                }

                $filename = bin2hex(random_bytes(16))
                    . '.' . $allowed[$mime];

                if (!move_uploaded_file(
                    $file['tmp_name'],
                    $folder . $filename
                )) {
                    throw new RuntimeException(
                        'Unable to upload banner image.'
                    );
                }

                $newFile = $folder . $filename;
                $image = 'assets/images/banners/' . $filename;
            }

            if ($action === 'add') {

                $stmt = $conn->prepare(
                    "INSERT INTO `BANNER`
                     (title, subtitle, image_path,
                      is_active, display_order)
                     VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "sssii",
                    $title,
                    $subtitle,
                    $image,
                    $is_active,
                    $display_order
                );

                $stmt->execute();

                $_SESSION['banner_message'] =
                    "Banner added successfully.";

            } else {

                $stmt = $conn->prepare(
                    "UPDATE `BANNER`
                     SET title = ?,
                         subtitle = ?,
                         image_path = ?,
                         is_active = ?,
                         display_order = ?
                     WHERE banner_id = ?"
                );

                $stmt->bind_param(
                    "sssiii",
                    $title,
                    $subtitle,
                    $image,
                    $is_active,
                    $display_order,
                    $id
                );

                $stmt->execute();

                $_SESSION['banner_message'] =
                    "Banner updated successfully.";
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

        $_SESSION['banner_error'] =
            'Database operation failed.';

    } catch (RuntimeException $e) {

        if ($newFile && is_file($newFile)) {
            unlink($newFile);
        }

        $_SESSION['banner_error'] = $e->getMessage();
    }

    header('Location: banners.php');
    exit;
}

// Retrieve all banners
$banners = $conn->query(
    "SELECT * FROM `BANNER`
     ORDER BY display_order ASC, banner_id ASC"
)->fetch_all(MYSQLI_ASSOC);

// Calculate banner statistics
$total_banners = count($banners);
$active_banners = 0;

foreach ($banners as $banner) {
    $active_banners += (int)$banner['is_active'];
}

$inactive_banners = $total_banners - $active_banners;

// Retrieve banner for editing
$edit_banner = null;

if (isset($_GET['edit'])) {

    $edit_id = (int)$_GET['edit'];

    $stmt = $conn->prepare(
        "SELECT * FROM `BANNER`
         WHERE banner_id = ?"
    );

    $stmt->bind_param("i", $edit_id);
    $stmt->execute();

    $edit_banner = $stmt->get_result()->fetch_assoc();
}

include __DIR__ . '/../includes/admin_head.php';
?>

<style>
.banner-btn {
    display: inline-block;
    padding: 10px 16px;
    background: #692536;
    color: white;
    border: none;
    border-radius: 9px;
    font: inherit;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}

.banner-btn:hover {
    opacity: .85;
}

.banner-btn-secondary {
    background: var(--teal, #347e76);
}

.banner-btn-delete {
    background: #f5dddd;
    color: #922e36;
}

.banner-btn-toggle {
    background: #f4e2a8;
    color: #79571b;
}

.banner-btn-small {
    padding: 7px 11px;
    font-size: .8rem;
}

.banner-toolbar {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.banner-input {
    padding: 10px 12px;
    border: 1px solid #d9cfbd;
    border-radius: 9px;
    font: inherit;
    background: white;
    box-sizing: border-box;
}

.banner-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.banner-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.banner-field label {
    font-size: .85rem;
    font-weight: 700;
}

.banner-full {
    grid-column: 1 / -1;
}

.banner-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.banner-item {
    display: grid;
    grid-template-columns: 180px minmax(0, 1fr) auto;
    gap: 20px;
    align-items: center;
    padding: 16px;
    border: 1px solid #e1d8c9;
    border-radius: 12px;
    background: #faf4ea;
}

.banner-image {
    width: 180px;
    height: 115px;
    object-fit: contain;
    background: #f0e6d3;
    border-radius: 10px;
}

.banner-title {
    font-size: 1.05rem;
    font-weight: 700;
    color: #692536;
    margin: 0 0 7px;
}

.banner-subtitle {
    font-size: .85rem;
    color: var(--muted, #75665c);
    margin-bottom: 12px;
    overflow-wrap: anywhere;
}

.banner-status {
    display: inline-block;
    padding: 5px 11px;
    border-radius: 20px;
    font-size: .78rem;
    font-weight: 700;
}

.banner-active {
    background: #dae8d4;
    color: #376b3d;
}

.banner-inactive {
    background: #e7e7e7;
    color: #666;
}

.banner-order {
    font-size: .8rem;
    color: #75665c;
    margin-left: 10px;
}

.banner-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}

.banner-message {
    padding: 14px;
    border-radius: 9px;
    background: #dae8d4;
    color: #376b3d;
    margin-bottom: 16px;
}

.banner-error {
    background: #f5dddd;
    color: #922e36;
}

.banner-kpi-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.banner-item[hidden],
#bannerForm[hidden],
#emptyBanners[hidden] {
    display: none !important;
}

@media (max-width: 900px) {
    .banner-item {
        grid-template-columns: 120px minmax(0, 1fr);
    }

    .banner-image {
        width: 120px;
        height: 95px;
    }

    .banner-actions {
        grid-column: 1 / -1;
    }
}

@media (max-width: 650px) {
    .banner-form-grid,
    .banner-kpi-grid {
        grid-template-columns: 1fr;
    }

    .banner-item {
        grid-template-columns: 1fr;
    }

    .banner-image {
        width: 100%;
        height: 150px;
    }
}
</style>

<!-- Success and error messages -->

<?php if (isset($_SESSION['banner_message'])): ?>

<div class="banner-message">
    <?= esc($_SESSION['banner_message']) ?>
</div>

<?php unset($_SESSION['banner_message']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['banner_error'])): ?>

<div class="banner-message banner-error">
    <?= esc($_SESSION['banner_error']) ?>
</div>

<?php unset($_SESSION['banner_error']); ?>
<?php endif; ?>

<!-- KPI Cards -->

<section class="kpi-grid banner-kpi-grid">

    <div class="kpi-card pink">
        <div class="kpi-label">Total Banners</div>
        <div class="kpi-value"><?= $total_banners ?></div>
        <div class="kpi-note">Promotional campaigns</div>
    </div>

    <div class="kpi-card green">
        <div class="kpi-label">Active Banners</div>
        <div class="kpi-value"><?= $active_banners ?></div>
        <div class="kpi-note">Enabled for storefront</div>
    </div>

    <div class="kpi-card amber">
        <div class="kpi-label">Inactive Banners</div>
        <div class="kpi-value"><?= $inactive_banners ?></div>
        <div class="kpi-note">Currently disabled</div>
    </div>

</section>

<!-- Add / Edit Banner Form -->

<section class="admin-card"
         id="bannerForm"
         <?= !$edit_banner ? 'hidden' : '' ?>>

    <div class="admin-card-header">
        <h2 class="admin-card-title">
            <?= $edit_banner ? 'Edit Banner' : 'Add New Banner' ?>
        </h2>
    </div>

    <form method="POST" enctype="multipart/form-data">

        <input type="hidden"
               name="csrf"
               value="<?= esc($_SESSION['banner_csrf']) ?>">

        <input type="hidden"
               name="action"
               value="<?= $edit_banner ? 'edit' : 'add' ?>">

        <input type="hidden"
               name="banner_id"
               value="<?= (int)($edit_banner['banner_id'] ?? 0) ?>">

        <div class="banner-form-grid">

            <div class="banner-field banner-full">
                <label for="bannerTitle">Banner Title *</label>

                <input class="banner-input"
                       id="bannerTitle"
                       name="title"
                       type="text"
                       maxlength="120"
                       required
                       placeholder="Enter promotional title"
                       value="<?= esc($edit_banner['title'] ?? '') ?>">
            </div>

            <div class="banner-field banner-full">
                <label for="bannerSubtitle">Subtitle</label>

                <textarea class="banner-input"
                          id="bannerSubtitle"
                          name="subtitle"
                          maxlength="255"
                          rows="3"
                          placeholder="Enter promotion details"><?= esc($edit_banner['subtitle'] ?? '') ?></textarea>
            </div>

            <div class="banner-field">
                <label for="displayOrder">Display Order *</label>

                <input class="banner-input"
                       id="displayOrder"
                       type="number"
                       name="display_order"
                       min="1"
                       required
                       value="<?= (int)($edit_banner['display_order'] ?? 1) ?>">
            </div>

            <div class="banner-field">
                <label for="bannerImage">Banner Image (Max 5 MB)</label>

                <input class="banner-input"
                       id="bannerImage"
                       type="file"
                       name="banner_image"
                       accept="image/jpeg,image/png,image/webp"
                       onchange="previewBanner(event)">
            </div>

            <div class="banner-field banner-full">

                <img id="imagePreview"
                     src="<?= $edit_banner
                         ? '/byte-me-cookies/' . esc($edit_banner['image_path'])
                         : '/byte-me-cookies/assets/images/three-cookies.png' ?>"
                     alt="Banner preview"
                     style="max-width:320px;
                            width:100%;
                            height:160px;
                            object-fit:contain;
                            border-radius:12px;
                            background:#f0e6d3;">
            </div>

            <div class="banner-full">
                <label>
                    <input type="checkbox"
                           name="is_active"
                           <?= (int)($edit_banner['is_active'] ?? 1)
                               ? 'checked' : '' ?>>

                    Activate this banner
                </label>
            </div>

            <div class="banner-full">

                <button class="banner-btn" type="submit">
                    <?= $edit_banner ? 'Save Changes' : 'Add Banner' ?>
                </button>

                <a href="banners.php"
                   class="banner-btn banner-btn-secondary">
                    Cancel
                </a>

            </div>

        </div>
    </form>

</section>

<!-- Promotional Banner List -->

<section class="admin-card">

    <div class="admin-card-header">

        <h2 class="admin-card-title">
            Promotional Banners
        </h2>

        <button type="button"
                class="banner-btn"
                onclick="openBannerForm()">
            + Add Banner
        </button>

    </div>

    <div class="banner-toolbar">

        <input class="banner-input"
               id="bannerSearch"
               type="search"
               placeholder="Search banners..."
               oninput="filterBanners()">

        <select class="banner-input"
                id="bannerStatus"
                onchange="filterBanners()">

            <option value="">All Status</option>
            <option value="1">Active</option>
            <option value="0">Inactive</option>

        </select>

    </div>

    <div class="banner-list">

        <?php foreach ($banners as $banner): ?>

        <article class="banner-item"
                 data-active="<?= (int)$banner['is_active'] ?>"
                 data-search="<?= esc(
                     $banner['title'] . ' ' . $banner['subtitle']
                 ) ?>">

            <img class="banner-image"
                 src="/byte-me-cookies/<?= esc($banner['image_path']) ?>"
                 alt="<?= esc($banner['title']) ?>">

            <div>

                <h3 class="banner-title">
                    <?= esc($banner['title']) ?>
                </h3>

                <p class="banner-subtitle">
                    <?= esc($banner['subtitle']) ?>
                </p>

                <span class="banner-status
                    <?= $banner['is_active']
                        ? 'banner-active'
                        : 'banner-inactive' ?>">

                    <?= $banner['is_active']
                        ? 'Active'
                        : 'Inactive' ?>

                </span>

                <span class="banner-order">
                    Display Order:
                    <?= (int)$banner['display_order'] ?>
                </span>

            </div>

            <div class="banner-actions">

                <!-- Edit -->

                <a href="?edit=<?= (int)$banner['banner_id'] ?>#bannerForm"
                   class="banner-btn banner-btn-secondary banner-btn-small">
                    Edit
                </a>

                <!-- Activate / Deactivate -->

                <form method="POST">

                    <input type="hidden"
                           name="csrf"
                           value="<?= esc($_SESSION['banner_csrf']) ?>">

                    <input type="hidden"
                           name="action"
                           value="toggle">

                    <input type="hidden"
                           name="banner_id"
                           value="<?= (int)$banner['banner_id'] ?>">

                    <button type="submit"
                            class="banner-btn banner-btn-toggle banner-btn-small">

                        <?= $banner['is_active']
                            ? 'Deactivate'
                            : 'Activate' ?>

                    </button>

                </form>

                <!-- Delete -->

                <form method="POST"
                      onsubmit="return confirm(
                          'Are you sure you want to delete this banner?'
                      );">

                    <input type="hidden"
                           name="csrf"
                           value="<?= esc($_SESSION['banner_csrf']) ?>">

                    <input type="hidden"
                           name="action"
                           value="delete">

                    <input type="hidden"
                           name="banner_id"
                           value="<?= (int)$banner['banner_id'] ?>">

                    <button type="submit"
                            class="banner-btn banner-btn-delete banner-btn-small">
                        Delete
                    </button>

                </form>

            </div>

        </article>

        <?php endforeach; ?>

        <p id="emptyBanners"
           style="text-align:center;padding:25px;"
           <?= $banners ? 'hidden' : '' ?>>

            No promotional banners found.

        </p>

    </div>

</section>

<script>
function openBannerForm() {

    if (new URLSearchParams(window.location.search).has('edit')) {
        window.location.href = 'banners.php?add=1#bannerForm';
        return;
    }

    const form = document.getElementById('bannerForm');

    form.hidden = false;

    form.scrollIntoView({
        behavior: 'smooth'
    });
}

function previewBanner(event) {

    const file = event.target.files[0];

    if (!file) return;

    const preview = document.getElementById('imagePreview');
    const url = URL.createObjectURL(file);

    preview.onload = () => URL.revokeObjectURL(url);
    preview.src = url;
}

function filterBanners() {

    const search = document.getElementById('bannerSearch')
        .value.toLowerCase();

    const status = document.getElementById('bannerStatus').value;

    let visible = 0;

    document.querySelectorAll('.banner-item').forEach(item => {

        const matchesSearch = item.dataset.search
            .toLowerCase().includes(search);

        const matchesStatus =
            status === '' || item.dataset.active === status;

        const show = matchesSearch && matchesStatus;

        item.hidden = !show;

        if (show) visible++;
    });

    document.getElementById('emptyBanners').hidden =
        visible !== 0;
}

if (new URLSearchParams(window.location.search).has('add')) {
    openBannerForm();
}
</script>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>
