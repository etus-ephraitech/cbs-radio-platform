<?php
/**
 * The gift cart: partner-shop gifts (Katale) waiting to be checked out. The delivery address, the arrival dates and
 * the payment are all on the shop's secure page, which "Continue to delivery and payment" opens.
 *
 * @var list<array{gift: array<string, mixed>, quantity: int, subtotal: float|int}> $rows
 * @var float|int $total
 * @var string    $currency
 * @var int       $maxLines
 * @var int       $maxQty
 */
$this->setVar('lean', true);
$this->setVar('fullTitle', null);
$this->setVar('pageTitle', 'Your gift cart');

$asset = static fn (string $path): string => base_url($path) . (is_file(FCPATH . $path) ? '?v=' . filemtime(FCPATH . $path) : '');
$rows  = $rows ?? [];
$items = array_sum(array_map(static fn (array $row): int => (int) $row['quantity'], $rows));
?>
<?= $this->extend(ui_layout('public')) ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= esc($asset('assets/css/site.css')) ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="ck-page">
    <section class="ck-hero">
        <div class="ck-wrap">
            <p class="ck-eyebrow"><?= cbs_icon_svg('truck', 1.1) ?> Delivered gifts</p>
            <h1>Your gift cart</h1>
            <p class="ck-lede">Gifts delivered by our partner shop. You give the delivery address and arrival dates, and pay, on the shop's secure page.</p>
        </div>
    </section>

    <div class="ck-wrap ck-lift">
        <?php if ($rows === []): ?>
            <div class="ck-card ck-card--pad">
                <div class="ck-empty">
                    <span class="ck-art ck-art--navy"><?= cbs_icon_svg('gift') ?></span>
                    <strong>Nothing here yet</strong>
                    <p>Your cart is empty.</p>
                    <a class="ck-btn ck-btn--ink" href="<?= site_url('gifts') ?>">Choose a gift</a>
                </div>
            </div>
        <?php else: ?>
            <div class="ck-layout">
                <div class="ck-main">
                    <section class="ck-panel" aria-labelledby="cartTitle">
                        <div class="ck-panel-head">
                            <span class="ck-art ck-art--red" aria-hidden="true"><?= cbs_icon_svg('gift') ?></span>
                            <div>
                                <h2 id="cartTitle"><?= $items ?> <?= $items === 1 ? 'gift' : 'gifts' ?> in your cart</h2>
                                <p>Change a quantity and the cart updates; set it to 0, or press Remove, to take a gift out.</p>
                            </div>
                        </div>

                        <form action="<?= site_url('gifts/cart/update') ?>" method="post" id="cartForm">
                            <?= csrf_field() ?>
                            <ul class="ct-lines">
                                <?php foreach ($rows as $row): ?>
                                    <?php
                                    $gift  = $row['gift'];
                                    $id    = (int) $gift['id'];
                                    $look  = cbs_gift_look($gift['type']);
                                    $stock = $gift['stock_available'] ?? null;
                                    $max   = $stock !== null ? max(1, min((int) $stock, (int) $maxQty)) : (int) $maxQty;
                                    ?>
                                    <li class="ct-line">
                                        <span class="ct-thumb gc-tone--<?= esc($look['tone'], 'attr') ?>" aria-hidden="true">
                                            <?php if (! empty($gift['image_url'])): ?>
                                                <img src="<?= esc($gift['image_url'], 'attr') ?>" alt="" loading="lazy" decoding="async">
                                            <?php else: ?>
                                                <?= cbs_icon_svg('truck', 1.6) ?>
                                            <?php endif; ?>
                                        </span>
                                        <div class="ct-info">
                                            <strong><?= esc($gift['name']) ?></strong>
                                            <p class="ct-meta">
                                                <?= cbs_money((float) $gift['price'], $gift['currency']) ?> each<?php if (! empty($gift['vendor_name'])): ?> &middot; From <?= esc($gift['vendor_name']) ?><?php endif; ?>
                                                <?php if (($gift['minimum_delivery_hours'] ?? null) !== null): ?>
                                                    <br>At least <?= esc($gift['minimum_delivery_hours']) ?> hours' notice
                                                <?php endif; ?>
                                            </p>
                                            <div class="ct-controls">
                                                <div class="gc-qty" data-qty>
                                                    <button type="button" data-qty-step="-1" aria-label="One fewer <?= esc($gift['name'], 'attr') ?>">&minus;</button>
                                                    <label class="ck-sr" for="q<?= $id ?>">Quantity of <?= esc($gift['name']) ?></label>
                                                    <input type="number" id="q<?= $id ?>" name="quantities[<?= $id ?>]" inputmode="numeric"
                                                           min="0" max="<?= esc($max, 'attr') ?>" value="<?= esc($row['quantity'], 'attr') ?>">
                                                    <button type="button" data-qty-step="1" aria-label="One more <?= esc($gift['name'], 'attr') ?>">+</button>
                                                </div>
                                                <button type="submit" form="remove<?= $id ?>" class="ct-remove">Remove</button>
                                            </div>
                                        </div>
                                        <span class="ct-subtotal"><?= cbs_money((float) $row['subtotal'], $gift['currency']) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <button type="submit" class="ck-btn ck-btn--ink ct-update">Update quantities</button>
                        </form>

                        <?php foreach ($rows as $row): ?>
                            <form id="remove<?= (int) $row['gift']['id'] ?>" action="<?= site_url('gifts/cart/remove/' . (int) $row['gift']['id']) ?>" method="post" hidden>
                                <?= csrf_field() ?>
                            </form>
                        <?php endforeach; ?>
                    </section>
                </div>

                <aside class="ck-aside">
                    <div class="ck-summary ck-summary--review">
                        <div class="ck-summary-head"><span class="ck-lampdot" aria-hidden="true"></span><h2>Order summary</h2></div>
                        <div class="ck-summary-body">
                            <div class="ck-sum-row"><span>Gifts</span><span><?= $items ?></span></div>
                            <div class="ck-sum-total"><span>Estimated total</span><strong><?= cbs_money((float) $total, $currency) ?></strong></div>
                            <p class="ck-hint" style="margin:.9rem 0 1.1rem">
                                This total is an estimate. The shop works out the final price, including any delivery fee, when you choose your
                                delivery on its page. Quantities are checked with the shop again when you continue.
                            </p>
                            <form action="<?= site_url('gifts/checkout') ?>" method="post">
                                <?= csrf_field() ?>
                                <button type="submit" class="ck-btn ck-btn--gold ck-btn--block ck-btn--lg">Continue to delivery and payment</button>
                            </form>
                            <a class="ck-btn ck-btn--line ck-btn--block" style="margin-top:.6rem" href="<?= site_url('gifts') ?>">Keep browsing</a>
                            <ul class="ck-trust">
                                <li><?= cbs_icon_svg('check', 1) ?> Pay on the shop's secure page</li>
                                <li><?= cbs_icon_svg('check', 1) ?> Pick the arrival date for each gift</li>
                            </ul>
                        </div>
                    </div>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc($asset('assets/js/site.js')) ?>" defer></script>
<?= $this->endSection() ?>
