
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
$cookies = $conn->query(
    "SELECT * FROM `COOKIE`
     ORDER BY cookie_id ASC"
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

<!-- Add and edit form -->

<section class="admin-card"
         id="cookieForm"
         <?= !$edit_cookie ? 'hidden' : '' ?>>

    <div class="admin-card-header">
        <h2 class="admin-card-title">
            <?= $edit_cookie ? 'Edit Cookie' : 'Add New Cookie' ?>
        </h2>
    </div>

    <form method="POST" enctype="multipart/form-data">

        <input type="hidden" name="csrf"
               value="<?= esc($_SESSION['cookie_csrf']) ?>">

        <input type="hidden" name="action"
               value="<?= $edit_cookie ? 'edit' : 'add' ?>">

        <input type="hidden" name="cookie_id"
               value="<?= (int)($edit_cookie['cookie_id'] ?? 0) ?>">

        <div class="cookie-form-grid">

            <div class="cookie-field">
                <label>Flavour Name *</label>
                <input class="cookie-input"
                       type="text"
                       name="flavour_name"
                       maxlength="100"
                       required
                       value="<?= esc($edit_cookie['flavour_name'] ?? '') ?>">
            </div>

            <div class="cookie-field">
                <label>Category *</label>
                <input class="cookie-input"
                       type="text"
                       name="category"
                       list="cookieCategories"
                       maxlength="40"
                       required
                       value="<?= esc($edit_cookie['category'] ?? '') ?>">

                <datalist id="cookieCategories">
                    <option value="Chocolate">
                    <option value="Specialty">
                    <option value="Nutty">
                    <option value="Local Fusion">
                    <option value="Classic">
                </datalist>
            </div>

            <div class="cookie-field">
                <label>Unit Price (RM) *</label>
                <input class="cookie-input"
                       type="number"
                       name="unit_price"
                       min="0"
                       max="99999999.99"
                       step="0.01"
                       required
                       value="<?= esc($edit_cookie['unit_price'] ?? '') ?>">
            </div>

            <div class="cookie-field">
                <label>Stock Quantity *</label>
                <input class="cookie-input"
                       type="number"
                       name="stock_qty"
                       min="0"
                       required
                       value="<?= esc($edit_cookie['stock_qty'] ?? 0) ?>">
            </div>

            <div class="cookie-field">
                <label>Status</label>
                <select class="cookie-select" name="status">
                    <?php foreach (
                        ['Available', 'Sold Out', 'Hidden'] as $s
                    ): ?>
                        <option value="<?= esc($s) ?>"
                            <?= ($edit_cookie['status'] ?? 'Available') === $s
                                ? 'selected' : '' ?>>
                            <?= esc($s) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="cookie-field">
                <label>Cookie Image (Max 5 MB)</label>
                <input class="cookie-input"
                       type="file"
                       name="cookie_image"
                       accept="image/jpeg,image/png,image/webp">
            </div>

            <div class="cookie-field cookie-full">
                <label>Description</label>
                <textarea class="cookie-input"
                          name="description"><?= esc($edit_cookie['description'] ?? '') ?></textarea>
            </div>

            <div class="cookie-field cookie-full">
                <label>Ingredients</label>
                <textarea class="cookie-input"
                          name="ingredients"><?= esc($edit_cookie['ingredients'] ?? '') ?></textarea>
            </div>

            <div class="cookie-full">
                <button class="cookie-btn" type="submit">
                    <?= $edit_cookie ? 'Save Changes' : 'Add Cookie' ?>
                </button>

                <a href="cookies.php"
                   class="cookie-btn cookie-btn-secondary">
                    Cancel
                </a>
            </div>

        </div>
    </form>
</section>

<!-- Cookie inventory -->

<section class="admin-card">

    <div class="admin-card-header">
        <h2 class="admin-card-title">Cookie Inventory</h2>

        <button type="button"
                class="cookie-btn"
                onclick="openCookieForm()">
            + Add Cookie
        </button>
    </div>

    <div class="cookie-toolbar">

        <input class="cookie-input"
               type="search"
               id="cookieSearch"
               placeholder="Search cookies..."
               oninput="filterCookies()">

        <select class="cookie-select"
                id="statusFilter"
                onchange="filterCookies()">
            <option value="">All Status</option>
            <option value="Available">Available</option>
            <option value="Sold Out">Sold Out</option>
            <option value="Hidden">Hidden</option>
        </select>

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

                            <strong>
                                <?= esc($cookie['flavour_name']) ?>
                            </strong>
                        </div>
                    </td>

                    <td><?= esc($cookie['category']) ?></td>

                    <td>
                        RM<?= number_format($cookie['unit_price'], 2) ?>
                    </td>

                    <td><?= (int)$cookie['stock_qty'] ?></td>

                    <td>
                        <span class="cookie-status cookie-<?= strtolower(
                            str_replace(' ', '-', $cookie['status'])
                        ) ?>">
                            <?= esc($cookie['status']) ?>
                        </span>
                    </td>

                    <td>
                        <div class="cookie-actions">

                            <a class="cookie-btn cookie-btn-secondary cookie-btn-small"
                               href="?edit=<?= (int)$cookie['cookie_id'] ?>#cookieForm">
                                Edit
                            </a>

                            <form method="POST"
                                  onsubmit="return confirm(
                                  'Delete this cookie? Cookies linked to orders will be hidden instead.'
                                  );">

                                <input type="hidden"
                                       name="csrf"
                                       value="<?= esc($_SESSION['cookie_csrf']) ?>">

                                <input type="hidden"
                                       name="action"
                                       value="delete">

                                <input type="hidden"
                                       name="cookie_id"
                                       value="<?= (int)$cookie['cookie_id'] ?>">

                                <button type="submit"
                                        class="cookie-btn cookie-btn-delete cookie-btn-small">
                                    Delete
                                </button>
                            </form>

                        </div>
                    </td>

                </tr>

            <?php endforeach; ?>

            <tr id="emptyCookies"
                <?= $cookies ? 'hidden' : '' ?>>
                <td colspan="6" style="text-align:center;">
                    No cookies found.
                </td>
            </tr>

            </tbody>
        </table>
    </div>
</section>

<script>
function openCookieForm() {
    if (new URLSearchParams(window.location.search).has('edit')) {
        window.location.href = 'cookies.php?add=1#cookieForm';
        return;
    }

    const form = document.getElementById('cookieForm');
    form.hidden = false;
    form.scrollIntoView({ behavior: 'smooth' });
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
</script>

<?php include __DIR__ . '/../includes/admin_foot.php'; ?>
