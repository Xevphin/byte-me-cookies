<?php
/**
 * Prints one cookie card (Figma "Cookie card" component).
 * Used by Home (best-sellers), Cookies menu and the "You might also like" row.
 * data-name / data-category let the live search filter cards without reloading the page.
 */
function render_cookie_card(array $c, bool $compact = false): void
{
    $id        = (int) $c['cookie_id'];
    $available = cookie_available($c);
    $detailUrl = 'cookie-details.php?id=' . $id;
    $short     = strtok((string) $c['description'], '.') . '.'; // first sentence only
    ?>
    <article class="cookie-card<?= $available ? '' : ' is-out' ?><?= $compact ? ' is-compact' : '' ?>"
             data-name="<?= e(strtolower($c['flavour_name'] . ' ' . $c['ingredients'])) ?>"
             data-category="<?= e($c['category'] ?? 'Cookies') ?>">
      <a href="<?= e($detailUrl) ?>" class="cookie-art <?= e(cookie_tint($id)) ?>" aria-label="View <?= e($c['flavour_name']) ?>">
        <img src="<?= e(cookie_image_url($c['image_path'])) ?>" alt="<?= e($c['flavour_name']) ?> cookie" loading="lazy" width="240" height="240">
      </a>
      <h3 class="cookie-name"><a href="<?= e($detailUrl) ?>"><?= e($c['flavour_name']) ?></a></h3>
      <?php if (!$compact): ?><p class="cookie-desc"><?= e($short) ?></p><?php endif; ?>
      <div class="price-row">
        <span class="price"><?= e(money($c['unit_price'])) ?></span>
        <?php if (!$compact): ?>
          <span class="badge <?= $available ? 'badge-ok' : 'badge-muted' ?>"><?= $available ? 'Available' : 'Out of Stock' ?></span>
        <?php endif; ?>
      </div>
      <?php if (!$compact): ?>
        <button type="button" class="btn btn-primary add-to-cart" data-cookie-id="<?= $id ?>" data-name="<?= e($c['flavour_name']) ?>"
                <?= $available ? '' : 'disabled aria-disabled="true"' ?>>
          <?= $available ? 'Add to Cart' : 'Out of Stock' ?>
        </button>
      <?php endif; ?>
    </article>
    <?php
}
