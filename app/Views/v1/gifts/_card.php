<?php
/**
 * One gift, as a card: the same on the homepage and in the gift shop, for our own gifts and partner-shop gifts
 * alike, so the visitor sees one catalogue. Only the button differs:
 *
 *   our gift (and a vendor gift paid through us)  "Add to a greeting": into the greeting flow, paid once with it.
 *                                                 In the shop also "or send it on its own" (the form below).
 *   partner-shop gift (Katale, hosted checkout)   "Add to cart", with a quantity in the shop; paid on the shop's page.
 *
 * Included with $this->include() after the page sets, with $this->setVar():
 *
 * @var array<string, mixed> $card          the gift row, with 'hosted' (true: bought with the gift cart)
 * @var string               $cardContext   'home' or 'shop'
 * @var int|null             $cardBookingId a greeting already made (gifts?booking_id=): our gifts are sent with it
 */
$cardContext ??= 'home';
$cardBookingId ??= null;

$id          = (int) $card['id'];
$hosted      = ! empty($card['hosted']);
$look        = cbs_gift_look($card['type']);
$image       = (string) ($card['image_url'] ?? '');
$stock       = isset($card['stock_available']) ? (int) $card['stock_available'] : null;
$outOfStock  = $hosted && $stock === 0;
$fewLeft     = $hosted && $stock !== null && $stock > 0 && $stock <= 5;
$maxQuantity = $stock !== null ? max(1, min($stock, \App\Libraries\GiftCart::MAX_QUANTITY)) : \App\Libraries\GiftCart::MAX_QUANTITY;
$notice      = $hosted && ($card['minimum_delivery_hours'] ?? null) !== null ? (int) $card['minimum_delivery_hours'] : null;
$sendAlone   = site_url('gifts?' . http_build_query(['gift' => $id])) . '#send';
?>
<li class="gc<?= $outOfStock ? ' gc--out' : '' ?>" id="gift-<?= $id ?>" data-gift-kind="<?= $hosted ? 'delivered' : 'greeting' ?>">
    <div class="gc-media gc-tone--<?= esc($look['tone'], 'attr') ?>">
        <?php if ($image !== ''): ?>
            <img src="<?= esc($image, 'attr') ?>" alt="" loading="lazy" decoding="async">
        <?php else: ?>
            <span class="gc-glyph" aria-hidden="true"><?= cbs_icon_svg($hosted ? 'truck' : $look['icon'], 2.2) ?></span>
        <?php endif; ?>

        <?php if ($hosted): ?>
            <span class="gc-badge gc-badge--delivered"><?= cbs_icon_svg('truck', .95) ?> Delivered to their door</span>
        <?php else: ?>
            <span class="gc-badge gc-badge--greeting"><?= cbs_icon_svg('mic', .95) ?> Goes with a greeting</span>
        <?php endif; ?>

        <?php if ($outOfStock): ?>
            <span class="gc-stock gc-stock--out">Out of stock</span>
        <?php elseif ($fewLeft): ?>
            <span class="gc-stock">Only <?= $stock ?> left</span>
        <?php endif; ?>
    </div>

    <div class="gc-body">
        <p class="gc-kind">
            <?= esc($hosted ? 'Delivered gift' : $look['label']) ?><?php if (! empty($card['vendor_name'])): ?> &middot; From <?= esc($card['vendor_name']) ?><?php endif; ?>
        </p>
        <h3 class="gc-name"><?= esc($card['name']) ?></h3>

        <?php if (! empty($card['description'])): ?>
            <p class="gc-desc" title="<?= esc($card['description'], 'attr') ?>"><?= esc(cbs_excerpt($card['description'], 140)) ?></p>
        <?php endif; ?>

        <?php if ($notice !== null): ?>
            <p class="gc-note"><?= cbs_icon_svg('clock', 1) ?> Needs at least <?= esc($notice) ?> hours' notice</p>
        <?php elseif (! $hosted): ?>
            <p class="gc-note"><?= cbs_icon_svg('check', 1) ?> One payment with your greeting</p>
        <?php endif; ?>

        <div class="gc-foot">
            <span class="gc-price"><?= cbs_money((float) $card['price'], $card['currency']) ?></span>

            <?php if ($hosted && $outOfStock): ?>
                <span class="gc-unavailable">Back soon</span>
            <?php elseif ($hosted): ?>
                <form class="gc-cart" action="<?= site_url('gifts/cart/add') ?>" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="gift_id" value="<?= esc($id, 'attr') ?>">
                    <?php if ($cardContext === 'shop'): ?>
                        <div class="gc-qty" data-qty>
                            <button type="button" data-qty-step="-1" aria-label="One fewer <?= esc($card['name'], 'attr') ?>">&minus;</button>
                            <label class="ck-sr" for="shopQty<?= $id ?>">Quantity of <?= esc($card['name']) ?></label>
                            <input type="number" name="quantity" id="shopQty<?= $id ?>" inputmode="numeric" min="1" max="<?= esc($maxQuantity, 'attr') ?>" value="1">
                            <button type="button" data-qty-step="1" aria-label="One more <?= esc($card['name'], 'attr') ?>">+</button>
                        </div>
                    <?php else: ?>
                        <input type="hidden" name="quantity" value="1">
                    <?php endif; ?>
                    <button type="submit" class="ck-btn ck-btn--gold gc-btn" aria-label="Add <?= esc($card['name'], 'attr') ?> to your cart"><?= cbs_icon_svg('gift', 1) ?> Add to cart</button>
                </form>
            <?php elseif ($cardBookingId !== null): ?>
                <a class="ck-btn ck-btn--ink gc-btn" href="<?= site_url('gifts?' . http_build_query(['booking_id' => $cardBookingId, 'gift' => $id])) ?>#send">Send with your greeting</a>
            <?php else: ?>
                <a class="ck-btn ck-btn--ink gc-btn" href="<?= site_url('booking?' . http_build_query(['gift' => $id])) ?>" aria-label="Add <?= esc($card['name'], 'attr') ?> to a greeting"><?= cbs_icon_svg('mic', 1) ?> Add to a greeting</a>
            <?php endif; ?>
        </div>

        <?php if (! $hosted && $cardBookingId === null && $cardContext === 'shop'): ?>
            <a class="gc-alt" href="<?= esc($sendAlone, 'attr') ?>">or send it on its own</a>
        <?php endif; ?>
    </div>
</li>
