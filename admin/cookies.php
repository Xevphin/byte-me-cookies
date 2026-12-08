<?php
require_once __DIR__ . '/../config/admin_check.php';
require_once __DIR__ . '/../config/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$page_title = "Manage Cookies";
$page_subtitle = "Manage cookie flavours, prices and stock availability";

if (empty($_SESSION['cookie_csrf'])) {
    $_SESSION['cookie_csrf'] = bin2hex(random_bytes(32));
}

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Handle add, edit and delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['cookie_csrf'],
        $_POST['csrf'] ?? ''
    )) {
        http_response_code(403);
        exit('Invalid request.');
    }

    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['cookie_id'] ?? 0);

    try {

        if ($action === 'delete') {

            // Preserve cookies linked to order history
            $stmt = $conn->prepare(
                "SELECT COUNT(*) AS total
                 FROM `ORDER_ITEM`
                 WHERE cookie_id = ?"
            );
            $stmt->bind_param("i", $id);
            $stmt->execute();

            $used = $stmt->get_result()
                         ->fetch_assoc()['total'];

            if ($used > 0) {
                $stmt = $conn->prepare(
                    "UPDATE `COOKIE`
                     SET status = 'Hidden'
                     WHERE cookie_id = ?"
                );
                $stmt->bind_param("i", $id);
                $stmt->execute();

                $_SESSION['cookie_message'] =
                    "Cookie hidden to preserve order history.";
            } else {
                $stmt = $conn->prepare(
                    "DELETE FROM `COOKIE`
                     WHERE cookie_id = ?"
                );
                $stmt->bind_param("i", $id);
                $stmt->execute();

                $_SESSION['cookie_message'] =
                    "Cookie deleted successfully.";
            }
        } elseif ($action === 'toggle_status') {

            $stmt = $conn->prepare(
                "UPDATE `COOKIE`
                 SET status = CASE WHEN status = 'Available' THEN 'Sold Out' ELSE 'Available' END
                 WHERE cookie_id = ?"
            );
            $stmt->bind_param("i", $id);
            $stmt->execute();

            $_SESSION['cookie_message'] = "Cookie availability updated.";
        } elseif ($action === 'add' || $action === 'edit') {

            $name = trim($_POST['flavour_name'] ?? '');
            $category = trim($_POST['category'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $ingredients = trim($_POST['ingredients'] ?? '');

            $price = filter_var(
                $_POST['unit_price'] ?? '',
                FILTER_VALIDATE_FLOAT
            );

            $stock = filter_var(
                $_POST['stock_qty'] ?? '',
                FILTER_VALIDATE_INT
            );

            $status = $_POST['status'] ?? 'Available';

            if (
                $name === '' ||
                strlen($name) > 100 ||
                $category === '' ||
                strlen($category) > 40 ||
                $price === false ||
                $price < 0 ||
                $price > 99999999.99 ||
                $stock === false ||
                $stock < 0 ||
                $stock > 2147483647 ||
                !in_array(
                    $status,
                    ['Available', 'Sold Out', 'Hidden'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Please enter valid cookie details.'
                );
            }

            if ($stock === 0 && $status === 'Available') {
                $status = 'Sold Out';
            }

            // Default product image
            $image = 'assets/images/three-cookies.png';

            // Keep existing image when editing
            if ($action === 'edit') {
                $stmt = $conn->prepare(
                    "SELECT image_path FROM `COOKIE`
                     WHERE cookie_id = ?"
                );
                $stmt->bind_param("i", $id);
                $stmt->execute();

                $existing = $stmt->get_result()->fetch_assoc();

                if (!$existing) {
                    throw new RuntimeException(
                        'Cookie not found.'
                    );
                }

                $image = $existing['image_path'];
            }

            // Optional image upload
            if (
                isset($_FILES['cookie_image']) &&
                $_FILES['cookie_image']['error'] !== UPLOAD_ERR_NO_FILE
            ) {
                $file = $_FILES['cookie_image'];

                if (
                    $file['error'] !== UPLOAD_ERR_OK ||
                    $file['size'] > 5 * 1024 * 1024
                ) {
                    throw new RuntimeException(
                        'Image upload failed. Maximum size is 5 MB.'
                    );
                }

                $imageInfo = getimagesize($file['tmp_name']);

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                $mime = $imageInfo['mime'] ?? '';

                if (!isset($allowed[$mime])) {
                    throw new RuntimeException(
                        'Only JPG, PNG and WEBP images are allowed.'
                    );
                }

                $folder = __DIR__ .
                    '/../assets/images/cookies/';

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
                        'Unable to save the image.'
                    );
                }

                $image = 'assets/images/cookies/' . $filename;
            }

            if ($action === 'add') {

                $stmt = $conn->prepare(
                    "INSERT INTO `COOKIE`
                     (flavour_name, category, description,
                      ingredients, unit_price, image_path,
                      stock_qty, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "ssssdsis",
                    $name,
                    $category,
                    $description,
                    $ingredients,
                    $price,
                    $image,
                    $stock,
                    $status
                );

                $stmt->execute();

                $_SESSION['cookie_message'] =
                    "Cookie added successfully.";

            } else {

                $stmt = $conn->prepare(
                    "UPDATE `COOKIE`
                     SET flavour_name = ?,
                         category = ?,
                         description = ?,
                         ingredients = ?,
                         unit_price = ?,
                         image_path = ?,
                         stock_qty = ?,
                         status = ?
                     WHERE cookie_id = ?"
                );

                $stmt->bind_param(
                    "ssssdsisi",
                    $name,
                    $category,
                    $description,
                    $ingredients,
                    $price,
                    $image,
                    $stock,
                    $status,
                    $id
                );

                $stmt->execute();

                $_SESSION['cookie_message'] =
                    "Cookie updated successfully.";
            }
        } else {
            throw new RuntimeException('Invalid action.');
        }

    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        $_SESSION['cookie_error'] =
            'Database operation failed.';
    } catch (RuntimeException $e) {
        $_SESSION['cookie_error'] = $e->getMessage();
    }

    header('Location: cookies.php');
    exit;
}

// Get cookie records
// Get cookie records + total units in past orders
$cookies = $conn->query(
    "SELECT c.*,
            COALESCE(SUM(oi.quantity), 0) AS in_past_orders
     FROM `COOKIE` c
     LEFT JOIN `ORDER_ITEM` oi ON oi.cookie_id = c.cookie_id
     GROUP BY c.cookie_id
     ORDER BY c.cookie_id ASC"
)->fetch_all(MYSQLI_ASSOC);

// Calculate statistics
$total_cookies = count($cookies);
$available = 0;
$sold_out = 0;
$total_stock = 0;

foreach ($cookies as $cookie) {
    $available += ($cookie['status'] === 'Available');
    $sold_out += ($cookie['status'] === 'Sold Out');
    $total_stock += (int)$cookie['stock_qty'];
}

// Get cookie for editing
$edit_cookie = null;

if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];

    $stmt = $conn->prepare(
        "SELECT * FROM `COOKIE`
         WHERE cookie_id = ?"
    );

    $stmt->bind_param("i", $edit_id);
    $stmt->execute();

    $edit_cookie = $stmt->get_result()->fetch_assoc();
}

include __DIR__ . '/../includes/admin_head.php';
?>

<style>
.cookie-toolbar {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}

.cookie-input,
.cookie-select {
    padding: 10px 12px;
    border: 1px solid #d9cfbd;
    border-radius: 9px;
    background: #fff;
    font: inherit;
    box-sizing: border-box;
}

.cookie-btn {
    display: inline-block;
    background: #692536;
    color: white;
    border: none;
    padding: 10px 16px;
    border-radius: 9px;
    font: inherit;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
}

.cookie-btn:hover {
    opacity: .85;
}

.cookie-btn-secondary {
    background: var(--teal, #347e76);
}

.cookie-btn-delete {
    background: #f5dddd;
    color: #922e36;
}

.cookie-btn-small {
    padding: 7px 10px;
    font-size: .8rem;
}

.cookie-product {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 180px;
}

.cookie-product img {
    width: 54px;
    height: 54px;
    object-fit: contain;
    border-radius: 10px;
    background: var(--cream, #faf4ea);
}

.cookie-status {
    padding: 5px 10px;
    border-radius: 20px;
    white-space: nowrap;
    font-size: .78rem;
    font-weight: 700;
}

.cookie-available {
    background: #dae8d4;
    color: #376b3d;
}

.cookie-sold-out {
    background: #f4e2a8;
    color: #8a6318;
}

.cookie-hidden {
    background: #e7e7e7;
    color: #666;
}

.cookie-actions {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.cookie-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.cookie-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.cookie-field label {
    font-size: .85rem;
    font-weight: 700;
}

.cookie-field textarea {
    min-height: 90px;
    resize: vertical;
}

.cookie-full {
    grid-column: 1 / -1;
}

.cookie-message {
    padding: 14px;
    border-radius: 9px;
    background: #dae8d4;
    color: #376b3d;
    margin-bottom: 16px;
}

.cookie-error {
    background: #f5dddd;
    color: #922e36;
}

@media (max-width: 650px) {
    .cookie-form-grid {
        grid-template-columns: 1fr;
    }
}

/* Figma-style table header, availability toggle & icon action buttons */
.admin-table-wrap {
    border: 1px solid #E6D5BA;
    border-radius: 16px;
    overflow: hidden;
}
.admin-table thead {
    background: #F1DFC4;
}
.avail-wrap {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}
.toggle-switch {
    position: relative;
    width: 38px;
    height: 22px;
    border-radius: 999px;
    border: none;
    background: #C5B9AA;
    cursor: pointer;
    padding: 0;
    transition: background 0.15s ease;
}
.toggle-switch::after {
    content: "";
    position: absolute;
    top: 3px;
    left: 3px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: #FFFDF8;
    transition: transform 0.15s ease;
}
.toggle-switch.is-on {
    background: #4F7048;
}
.toggle-switch.is-on::after {
    transform: translateX(16px);
}
.icon-action-btn {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    border: 1px solid #DFCEB8;
    background: #FFFDF8;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    text-decoration: none;
    color: #2E7D7A;
}
.icon-action-btn:hover { background: #F5EBD8; }
.icon-action-btn.is-delete { color: #B3392B; }
/* Polished Add Cookie pill + Icon Search & Filter */
.cookie-btn-pill {
    border-radius: 999px;
    padding: 10px 22px;
    background: #7B2D3A;
    font-size: 0.88rem;
}
.cookie-search-wrap,
.cookie-filter-wrap {
    position: relative;
    display: inline-flex;
    align-items: center;
}
.cookie-search-wrap svg,
.cookie-filter-wrap svg {
    position: absolute;
    left: 13px;
    color: #7A6258;
    pointer-events: none;
}
.cookie-search-wrap .cookie-input {
    padding-left: 38px;
    border-radius: 999px;
    min-width: 240px;
}
.cookie-filter-wrap .cookie-select {
    padding-left: 36px;
    padding-right: 16px;
    border-radius: 999px;
    cursor: pointer;
}
#cookieForm {
    border: 2px solid #7B2D3A;
    border-radius: 22px;
    max-width: 620px;
    background: #FFFDF8;
}
.cookie-photo-banner {
    position: relative;
    display: flex;
    align-items: center;
    gap: 16px;
    background: #F6E2A8;
    border-radius: 16px;
    padding: 14px 18px;
    cursor: pointer;
    margin-bottom: 6px;
}
.cookie-photo-banner input[type="file"] {
    position: absolute;
    inset: 0;
    opacity: 0;
    cursor: pointer;
}
.cookie-photo-preview {
    width: 68px;
    height: 68px;
    border-radius: 50%;
    object-fit: contain;
    background: #FFFDF8;
    padding: 4px;
    flex-shrink: 0;
}
.cookie-photo-cta {
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 800;
    font-size: 0.94rem;
    color: #7B2D3A;
}
.cookie-photo-hint {
    font-size: 0.78rem;
    color: #7A6258;
    margin-top: 2px;
}
#cookieForm .cookie-input,
#cookieForm .cookie-select {
    border-radius: 14px;
    padding: 11px 14px;
    background: #FFFDF8;
}
.cookie-form-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-top: 6px;
}
.cookie-btn-outline {
    background: #FFFDF8;
    color: #7B2D3A;
    border: 1.5px solid #7B2D3A;
    border-radius: 999px;
    text-align: center;
    padding: 11px 18px;
}

/* Custom Delete / Hide Confirmation Modal */
.delete-modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(42, 22, 18, 0.55);
    z-index: 120;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.delete-modal-backdrop.is-open {
    display: flex;
}
.delete-modal-card {
    background: #FFFDF8;
    border: 1.5px solid #B3392B;
    border-radius: 20px;
    padding: 24px 26px;
    max-width: 520px;
    width: 100%;
    display: flex;
    align-items: flex-start;
    gap: 16px;
    box-shadow: 0 20px 48px rgba(0, 0, 0, 0.28);
}
.delete-modal-icon {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #FDECEA;
    color: #B3392B;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.delete-modal-title {
    font-family: Georgia, serif;
    font-size: 1.2rem;
    color: #3A2320;
    margin: 0 0 6px;
}
.delete-modal-text {
    font-size: 0.88rem;
    color: #7A6258;
    line-height: 1.45;
    margin: 0 0 18px;
}
.delete-modal-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}
.btn-modal-cancel {
    padding: 10px 22px;
    border-radius: 999px;
    border: 1.5px solid #7B2D3A;
    background: #FFFDF8;
    color: #7B2D3A;
    font: inherit;
    font-weight: 700;
    cursor: pointer;
}
.btn-modal-danger {
    padding: 10px 22px;
    border-radius: 999px;
    border: none;
    background: #B3392B;
    color: #FFFDF8;
    font: inherit;
    font-weight: 700;
    cursor: pointer;
}
.btn-modal-danger:hover { opacity: 0.9; }

/* Centered Blocking Modal for Add / Edit Cookie */
.cookie-modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(42, 22, 18, 0.58);
    z-index: 110;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.cookie-modal-backdrop.is-open {
    display: flex;
}
#cookieForm {
    max-width: 500px;
    width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    margin: 0;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.34);
}
#cookieForm .cookie-form-grid {
    grid-template-columns: 1fr;
    gap: 13px;
}
.modal-close-x {
    border: none;
    background: transparent;
    color: #7B2D3A;
    font-size: 1.85rem;
    line-height: 1;
    padding: 2px 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    text-decoration: none;
    flex-shrink: 0;
}
.modal-close-x:hover {
    opacity: 0.7;
}
.req-star {
    color: #B3392B;
    font-weight: 800;
}

/* Clean Edit cookie photo (no white ring) + Add cookie upload circle */
.cookie-photo-preview {
    background: transparent;
    padding: 0;
    border-radius: 50%;
}
.cookie-photo-placeholder {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    background: #FFFDF8;
    color: #7B2D3A;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

/* Status toggle row inside Add/Edit form */
.form-status-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 6px 2px;
}

/* Polished Filter Dropdown (replaces ugly OS arrow) */
.cookie-filter-wrap .cookie-select {
    appearance: none;
    -webkit-appearance: none;
    padding: 10px 36px 10px 36px;
    border-radius: 999px;
    border: 1px solid #DFCEB8;
    background: #FFFDF8;
    color: #3A2320;
    font-weight: 700;
    font-size: 0.85rem;
}
.cookie-filter-chevron {
    position: absolute;
    right: 13px;
    left: auto !important;
    color: #7A6258;
    pointer-events: none;
}

@media (max-width: 1080px) {
    .cookies-workspace { grid-template-columns: 1fr; }
    #cookieForm { position: static; }
}
</style>

<!-- Success and error messages -->

<?php if (isset($_SESSION['cookie_message'])): ?>
<div class="cookie-message">
    <?= esc($_SESSION['cookie_message']) ?>
</div>
<?php unset($_SESSION['cookie_message']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['cookie_error'])): ?>
<div class="cookie-message cookie-error">
    <?= esc($_SESSION['cookie_error']) ?>
</div>
<?php unset($_SESSION['cookie_error']); ?>
<?php endif; ?>

<!-- Statistics -->

<section class="kpi-grid">

    <div class="kpi-card pink">
        <div class="kpi-label">Total Cookies</div>
        <div class="kpi-value"><?= $total_cookies ?></div>
        <div class="kpi-note">Cookie flavours</div>
    </div>

    <div class="kpi-card green">
        <div class="kpi-label">Available</div>
        <div class="kpi-value"><?= $available ?></div>
        <div class="kpi-note">Ready for orders</div>
    </div>

    <div class="kpi-card amber">
        <div class="kpi-label">Sold Out</div>
        <div class="kpi-value"><?= $sold_out ?></div>
        <div class="kpi-note">Restock required</div>
    </div>

    <div class="kpi-card teal">
        <div class="kpi-label">Total Stock</div>
        <div class="kpi-value"><?= $total_stock ?></div>
        <div class="kpi-note">Cookies in inventory</div>
    </div>

</section>

<!-- Cookie inventory -->

<section class="admin-card">

    <div class="admin-card-header">
        <h2 class="admin-card-title">Cookie Inventory</h2>

        <button type="button"
                class="cookie-btn cookie-btn-pill"
                onclick="openCookieForm()">
            + Add Cookie
        </button>
    </div>

        <div class="cookie-toolbar">
        <div class="cookie-search-wrap">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
            </svg>
            <input class="cookie-input"
                   type="search"
                   id="cookieSearch"
                   placeholder="Search cookies..."
                   oninput="filterCookies()">
        </div>

        <div class="cookie-filter-wrap">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
            </svg>
            <select class="cookie-select"
                    id="statusFilter"
                    aria-label="Filter by status"
                    onchange="filterCookies()">
                <option value="">All Status</option>
                <option value="Available">Available</option>
                <option value="Sold Out">Sold Out</option>
                <option value="Hidden">Hidden</option>
            </select>
            <svg class="cookie-filter-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"/>
            </svg>
        </div>
    </div>

    <div class="admin-table-wrap">

        <table class="admin-table" id="cookieTable">

            <thead>
                <tr>
                    <th>Cookie Flavour</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th>Status</th>
                    <th>In Past Orders</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

            <?php foreach ($cookies as $cookie): ?>

                <tr data-status="<?= esc($cookie['status']) ?>"
                    data-search="<?= esc(
                        $cookie['flavour_name'] . ' ' .
                        $cookie['category']
                    ) ?>">

                    <td>
                        <div class="cookie-product">
                            <img src="/byte-me-cookies/<?= esc($cookie['image_path']) ?>"
                                 alt="<?= esc($cookie['flavour_name']) ?>">
                            <strong><?= esc($cookie['flavour_name']) ?></strong>
                        </div>
                    </td>

                    <td><?= esc($cookie['category']) ?></td>

                    <td>RM<?= number_format($cookie['unit_price'], 2) ?></td>

                    <td><?= (int)$cookie['stock_qty'] ?></td>

                    <td>
                        <div class="avail-wrap">
                            <form method="POST" style="margin:0;">
                                <input type="hidden" name="csrf" value="<?= esc($_SESSION['cookie_csrf']) ?>">
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="cookie_id" value="<?= (int)$cookie['cookie_id'] ?>">
                                <button type="submit"
                                        class="toggle-switch <?= $cookie['status'] === 'Available' ? 'is-on' : '' ?>"
                                        title="Toggle availability"
                                        aria-label="Toggle availability for <?= esc($cookie['flavour_name']) ?>"></button>
                            </form>
                            <span class="cookie-status cookie-<?= strtolower(str_replace(' ', '-', $cookie['status'])) ?>">
                                <?= esc($cookie['status']) ?>
                            </span>
                        </div>
                    </td>

                    <td><strong><?= (int)$cookie['in_past_orders'] ?></strong></td>

                    <td>
                        <div class="cookie-actions">
                            <a class="icon-action-btn"
                               href="?edit=<?= (int)$cookie['cookie_id'] ?>#cookieForm"
                               title="Edit cookie" aria-label="Edit <?= esc($cookie['flavour_name']) ?>">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>
                                </svg>
                            </a>
                            <button type="button"
                                    class="icon-action-btn is-delete"
                                    title="Delete cookie"
                                    aria-label="Delete <?= esc($cookie['flavour_name']) ?>"
                                    onclick="openDeleteModal(<?= (int)$cookie['cookie_id'] ?>, <?= htmlspecialchars(json_encode($cookie['flavour_name']), ENT_QUOTES, 'UTF-8') ?>, <?= (int)$cookie['in_past_orders'] ?>)">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>
                                </svg>
                            </button>
                        </div>
                    </td>

                </tr>

            <?php endforeach; ?>

            <tr id="emptyCookies"
                <?= $cookies ? 'hidden' : '' ?>>
                <td colspan="7" style="text-align:center;">
                    No cookies found.
                </td>
            </tr>

            </tbody>
        </table>
    </div>
</section>
<!-- Add and edit form modal (blocks background until Save or Cancel) -->
<div id="cookieModal" class="cookie-modal-backdrop <?= $edit_cookie ? 'is-open' : '' ?>" role="dialog" aria-modal="true" aria-labelledby="cookieModalTitle">
<section class="admin-card" id="cookieForm">

    <div class="admin-card-header">
        <h2 class="admin-card-title" id="cookieModalTitle">
            <?= $edit_cookie ? 'Edit cookie' : 'Add new cookie' ?>
        </h2>
        <?php if ($edit_cookie): ?>
            <a href="cookies.php" class="modal-close-x" aria-label="Close" title="Close">&times;</a>
        <?php else: ?>
            <button type="button" class="modal-close-x" onclick="closeCookieForm()" aria-label="Close" title="Close">&times;</button>
        <?php endif; ?>
    </div>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= esc($_SESSION['cookie_csrf']) ?>">
        <input type="hidden" name="action" value="<?= $edit_cookie ? 'edit' : 'add' ?>">
        <input type="hidden" name="cookie_id" value="<?= (int)($edit_cookie['cookie_id'] ?? 0) ?>">

        <!-- Photo Banner: upload icon for Add, crisp cookie photo for Edit -->
        <label class="cookie-photo-banner">
            <?php if ($edit_cookie): ?>
                <img id="cookiePhotoPreview"
                     class="cookie-photo-preview"
                     src="/byte-me-cookies/<?= esc($edit_cookie['image_path']) ?>"
                     alt="Cookie preview">
            <?php else: ?>
                <span id="cookiePhotoPlaceholder" class="cookie-photo-placeholder" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
                    </svg>
                </span>
                <img id="cookiePhotoPreview" class="cookie-photo-preview" src="" alt="Cookie preview" hidden>
            <?php endif; ?>
            <div>
                <div class="cookie-photo-cta">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
                    </svg>
                    <span><?= $edit_cookie ? 'Change photo' : 'Upload cookie photo' ?></span>
                </div>
                <div class="cookie-photo-hint" id="cookiePhotoHint">JPG, PNG or WEBP, max 5 MB</div>
            </div>
            <input type="file" name="cookie_image" accept="image/jpeg,image/png,image/webp" onchange="previewCookiePhoto(event)">
        </label>

        <div class="cookie-form-grid" style="margin-top: 14px;">
            <div class="cookie-field">
                <label>Cookie name <span class="req-star">*</span></label>
                <input class="cookie-input" type="text" name="flavour_name" maxlength="100" required
                       placeholder="e.g. Classic Sea Salt Choc Chip"
                       value="<?= esc($edit_cookie['flavour_name'] ?? '') ?>">
            </div>

            <div class="cookie-field">
                <label>Category <span class="req-star">*</span></label>
                <input class="cookie-input" type="text" name="category" list="cookieCategories" maxlength="40" required
                       placeholder="e.g. Chocolate"
                       value="<?= esc($edit_cookie['category'] ?? '') ?>">
                <datalist id="cookieCategories">
                    <option value="Chocolate"><option value="Specialty"><option value="Nutty"><option value="Local Fusion"><option value="Classic">
                </datalist>
            </div>

            <div class="cookie-field">
                <label>Description <span class="req-star">*</span></label>
                <textarea class="cookie-input" name="description" placeholder="Short flavour description..."><?= esc($edit_cookie['description'] ?? '') ?></textarea>
            </div>

            <div class="cookie-field">
                <label>Ingredients</label>
                <textarea class="cookie-input" name="ingredients" placeholder="Wheat flour, butter, brown sugar..."><?= esc($edit_cookie['ingredients'] ?? '') ?></textarea>
            </div>

            <div class="cookie-field">
                <label>Price (RM) <span class="req-star">*</span></label>
                <input class="cookie-input" type="number" name="unit_price" min="0" max="99999999.99" step="0.01" required
                       placeholder="5.00"
                       value="<?= esc($edit_cookie['unit_price'] ?? '') ?>">
            </div>

            <div class="cookie-field">
                <label>Stock Quantity <span class="req-star">*</span></label>
                <input class="cookie-input" type="number" name="stock_qty" min="0" required
                       value="<?= esc($edit_cookie['stock_qty'] ?? 0) ?>">
            </div>

            <?php $formStatus = $edit_cookie['status'] ?? 'Available'; ?>
            <div class="form-status-row">
                <label style="font-size:0.85rem; font-weight:700;">Availability</label>
                <div class="avail-wrap">
                    <input type="hidden" name="status" id="formStatusInput" value="<?= esc($formStatus) ?>">
                    <button type="button"
                            id="formStatusToggle"
                            class="toggle-switch <?= $formStatus === 'Available' ? 'is-on' : '' ?>"
                            onclick="toggleFormStatus()"
                            aria-label="Toggle cookie availability"></button>
                    <span id="formStatusBadge" class="cookie-status cookie-<?= strtolower(str_replace(' ', '-', $formStatus)) ?>">
                        <?= esc($formStatus) ?>
                    </span>
                </div>
            </div>

            <div class="cookie-form-actions">
                <?php if ($edit_cookie): ?>
                    <a href="cookies.php" class="cookie-btn cookie-btn-outline">Cancel</a>
                <?php else: ?>
                    <button type="button" class="cookie-btn cookie-btn-outline" onclick="closeCookieForm()">Cancel</button>
                <?php endif; ?>
                <button class="cookie-btn cookie-btn-pill" id="saveCookieBtn" type="submit">
                    <?= $edit_cookie ? 'Save Cookie' : 'Add Cookie' ?>
                </button>
            </div>
        </div>
    </form>
</section>
</div>
<!-- Custom Delete / Hide Confirmation Modal -->
<div id="deleteModal" class="delete-modal-backdrop" onclick="if (event.target === this) closeDeleteModal()">
    <div class="delete-modal-card" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
        <div class="delete-modal-icon" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
        </div>
        <div>
            <h3 id="deleteModalTitle" class="delete-modal-title">Delete cookie?</h3>
            <p id="deleteModalText" class="delete-modal-text"></p>
            <form method="POST" class="delete-modal-actions" style="margin:0;">
                <input type="hidden" name="csrf" value="<?= esc($_SESSION['cookie_csrf']) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="cookie_id" id="deleteModalCookieId" value="0">
                <button type="button" class="btn-modal-cancel" onclick="closeDeleteModal()">Cancel</button>
                <button type="submit" id="deleteModalConfirmBtn" class="btn-modal-danger">Hide Cookie</button>
            </form>
        </div>
    </div>
</div>

<script>
function openCookieForm() {
    if (new URLSearchParams(window.location.search).has('edit')) {
        window.location.href = 'cookies.php?add=1';
        return;
    }

    document.getElementById('cookieModal').classList.add('is-open');
    document.body.style.overflow = 'hidden';
}

function closeCookieForm() {
    document.getElementById('cookieModal').classList.remove('is-open');
    document.body.style.overflow = '';
}

function filterCookies() {
    const search = document.getElementById('cookieSearch')
        .value.toLowerCase();

    const status = document.getElementById('statusFilter').value;

    let visible = 0;

    document.querySelectorAll(
        '#cookieTable tbody tr[data-status]'
    ).forEach(row => {

        const matchesSearch = row.dataset.search
            .toLowerCase().includes(search);

        const matchesStatus =
            status === '' || row.dataset.status === status;

        const show = matchesSearch && matchesStatus;

        row.hidden = !show;

        if (show) visible++;
    });

    document.getElementById('emptyCookies').hidden =
        visible !== 0;
}

if (new URLSearchParams(window.location.search).has('add')) {
    openCookieForm();
}

function previewCookiePhoto(e) {
    const file = e.target.files && e.target.files[0];
    if (!file) return;
    document.getElementById('cookiePhotoHint').textContent = file.name;
    const reader = new FileReader();
    reader.onload = ev => {
        const img = document.getElementById('cookiePhotoPreview');
        const ph = document.getElementById('cookiePhotoPlaceholder');
        img.src = ev.target.result;
        img.hidden = false;
        if (ph) ph.hidden = true;
    };
    reader.readAsDataURL(file);
}

function toggleFormStatus() {
    const input = document.getElementById('formStatusInput');
    const btn = document.getElementById('formStatusToggle');
    const badge = document.getElementById('formStatusBadge');
    const isNowAvail = input.value !== 'Available';
    input.value = isNowAvail ? 'Available' : 'Sold Out';
    btn.classList.toggle('is-on', isNowAvail);
    badge.textContent = input.value;
    badge.className = 'cookie-status ' + (isNowAvail ? 'cookie-available' : 'cookie-sold-out');
}

function openDeleteModal(id, name, pastOrders) {
    document.getElementById('deleteModalCookieId').value = id;
    document.getElementById('deleteModalTitle').textContent = 'Delete "' + name + '"?';
    if (pastOrders > 0) {
        document.getElementById('deleteModalText').textContent =
            'This cookie appears in ' + pastOrders + ' past order' + (pastOrders === 1 ? '' : 's') +
            ', so it will be hidden from the menu instead of erased. Order history stays complete.';
        document.getElementById('deleteModalConfirmBtn').textContent = 'Hide Cookie';
    } else {
        document.getElementById('deleteModalText').textContent =
            'This cookie has no past orders and will be permanently deleted from the menu.';
        document.getElementById('deleteModalConfirmBtn').textContent = 'Delete Cookie';
    }
    document.getElementById('deleteModal').classList.add('is-open');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.remove('is-open');
}

const cookieFormEl = document.querySelector('#cookieForm form');
const saveCookieBtn = document.getElementById('saveCookieBtn');
if (cookieFormEl && saveCookieBtn) {
    const defaultLabel = saveCookieBtn.textContent.trim();
    cookieFormEl.addEventListener('submit', function (e) {
        if (saveCookieBtn.disabled) {
            e.preventDefault();
            return;
        }
        saveCookieBtn.disabled = true;
        saveCookieBtn.classList.add('is-loading');
        saveCookieBtn.innerHTML = '<span class="btn-spinner" aria-hidden="true"></span> Saving...';
    });
    window.addEventListener('pageshow', function () {
        saveCookieBtn.disabled = false;
        saveCookieBtn.classList.remove('is-loading');
        saveCookieBtn.textContent = defaultLabel;
    });
}
</script>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>
