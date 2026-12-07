<?php
/**
 * The gift shop: every gift in one grid, ours and the partner shop's mixed together, each a card (gifts/_card).
 *
 *   our gifts           "Add to a greeting" (paid once with it), or sent on their own with the form at the bottom
 *   partner-shop gifts  "Add to cart", then delivery details and payment on the shop's secure page
 *
 * With ?booking_id= the visitor already made a greeting: our gifts are sent with it, through the same form.
 * With ?gift= (a card's "or send it on its own") that gift is picked in the form, and the form is opened.
 *
 * @var list<array<string, mixed>> $shopGifts   every gift for the grid, each with 'hosted'
 * @var list<array<string, mixed>> $gifts       ours, ordered with the form below
 * @var list<array<string, mixed>> $hostedGifts the partner shop's (Katale), bought with the cart
 * @var int                        $cartCount
 * @var int|null                   $bookingId
 */
$this->setVar('lean', true);
$this->setVar('fullTitle', null); // the page title below names this page; never a title left from another page
$this->setVar('pageTitle', 'Send a gift');
$this->setVar('metaDescription', 'Send an e-card, airtime, a shout-out, a song dedication or a delivered gift through CBS Radio.');

$asset       = static fn (string $path): string => base_url($path) . (is_file(FCPATH . $path) ? '?v=' . filemtime(FCPATH . $path) : '');
$errors      = (array) (session('errors') ?? []);
$gifts       = $gifts ?? [];
$hostedGifts = $hostedGifts ?? [];
$shopGifts   = $shopGifts ?? array_merge(
    array_map(static fn (array $gift): array => $gift + ['hosted' => false], $gifts),
    array_map(static fn (array $gift): array => $gift + ['hosted' => true], $hostedGifts),
);
$cartCount   = (int) ($cartCount ?? 0);
$bookingId   = ! empty($bookingId) ? (int) $bookingId : null;
$picked      = (string) service('request')->getGet('gift'); // a card's "or send it on its own"
$oldGift     = (string) old('gift_id') !== '' ? (string) old('gift_id') : (ctype_digit($picked) ? $picked : '');
$tick        = cbs_icon_svg('check', .95);

// The form opens by itself when there is something in it to finish: a gift picked from a card, a greeting to add
// it to, or a submission that came back with errors.
$sendOpen = $bookingId !== null || $oldGift !== '' || $errors !== [] || (string) old('sender_name') !== '';

$greetingCount  = count(array_filter($shopGifts, static fn (array $gift): bool => empty($gift['hosted'])));
$deliveredCount = count($shopGifts) - $greetingCount;
$giftWord       = static fn (int $n): string => $n . ' ' . ($n === 1 ? 'gift' : 'gifts');
?>
<?= $this->extend(ui_layout('public')) ?>

<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= esc($asset('assets/css/site.css')) ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="ck-page">
    <section class="ck-hero">
        <div class="ck-wrap">
            <p class="ck-eyebrow"><?= cbs_icon_svg('gift', 1.1) ?> Gifts</p>
            <h1>Send a gift</h1>
            <p class="ck-lede">Add one of ours to a greeting on air and pay once, or choose something from our partner shop to be delivered to their door.</p>
        </div>
    </section>

    <div class="ck-wrap ck-lift">
        <?php if ($errors !== []): ?>
            <div class="ck-alert ck-alert--error" role="alert">
                <?= cbs_icon_svg('alert', 1.25) ?>
                <div>
                    <strong>Please check a few things:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($bookingId !== null): ?>
            <div class="ck-alert ck-alert--info" style="margin-bottom:1.25rem">
                <?= cbs_icon_svg('radio', 1.25) ?>
                <div>This gift will be sent along with your greeting (ref <?= esc(cbs_booking_reference($bookingId)) ?>).</div>
            </div>
        <?php endif; ?>

        <?php if ($shopGifts === []): ?>
            <div class="ck-card ck-card--pad">
                <div class="ck-empty">
                    <span class="ck-art ck-art--navy"><?= cbs_icon_svg('gift') ?></span>
                    <strong>Nothing in the gift shop today</strong>
                    <p>No gifts are available right now.</p>
                    <a class="ck-btn ck-btn--ink" href="<?= site_url('booking') ?>">Send a greeting instead</a>
                </div>
            </div>
        <?php else: ?>
            <div class="gs-toolbar">
                <?php if ($greetingCount > 0 && $deliveredCount > 0): ?>
                    <div class="gs-filters" data-gift-filter role="group" aria-label="Show gifts" hidden>
                        <button type="button" class="gs-filter" data-kind="all" aria-pressed="true">All <span><?= count($shopGifts) ?></span></button>
                        <button type="button" class="gs-filter" data-kind="greeting" aria-pressed="false">With a greeting <span><?= $greetingCount ?></span></button>
                        <button type="button" class="gs-filter" data-kind="delivered" aria-pressed="false">Delivered <span><?= $deliveredCount ?></span></button>
                    </div>
                <?php endif; ?>
                <p class="gs-count" data-gift-count aria-live="polite"><?= esc($giftWord(count($shopGifts))) ?></p>
                <?php if ($cartCount > 0): ?>
                    <a class="ck-btn ck-btn--gold gs-cartbtn" href="<?= site_url('gifts/cart') ?>"><?= cbs_icon_svg('gift', 1) ?> View cart (<?= esc($cartCount) ?>)</a>
                <?php endif; ?>
            </div>

            <ul class="gc-grid" data-gift-grid>
                <?php foreach ($shopGifts as $gift): ?>
                    <?php $this->setVar('card', $gift)->setVar('cardContext', 'shop')->setVar('cardBookingId', $bookingId); ?>
                    <?= $this->include(ui_view_path('gifts/_card')) ?>
                <?php endforeach; ?>
            </ul>

            <?php if ($deliveredCount > 0): ?>
                <p class="gs-howto">
                    <?= cbs_icon_svg('truck', 1) ?>
                    Gifts delivered to their door come from our partner shop. Add as many as you like, then give the delivery address, pick the arrival dates and pay on the shop's secure page.
                </p>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($gifts !== []): ?>
            <details class="gs-send" id="send"<?= $sendOpen ? ' open' : '' ?>>
                <summary>
                    <span class="ck-art ck-art--navy" aria-hidden="true"><?= cbs_icon_svg('gift') ?></span>
                    <span>
                        <strong><?= $bookingId !== null ? 'Send a gift with your greeting' : 'Send a gift on its own' ?></strong>
                        <small><?= $bookingId !== null ? 'Choose one of ours, tell us who it is for, and pay by Mobile Money.' : 'No greeting on air: just the gift, with its own reference, paid by Mobile Money.' ?></small>
                    </span>
                </summary>

                <div class="gs-send-body">
                    <form action="<?= site_url('gifts') ?>" method="post" id="giftForm" class="ck-layout">
                        <?= csrf_field() ?>
                        <?php if ($bookingId !== null): ?>
                            <input type="hidden" name="booking_id" value="<?= esc($bookingId, 'attr') ?>">
                        <?php endif; ?>

                        <div class="ck-main">
                            <section class="ck-panel" aria-labelledby="giftChooseTitle">
                                <div class="ck-panel-head">
                                    <span class="ck-num" aria-hidden="true">1</span>
                                    <div>
                                        <h2 id="giftChooseTitle">Choose a gift</h2>
                                        <p>Paid on its own, with its own reference.</p>
                                    </div>
                                </div>
                                <div class="gs-pick" role="radiogroup" aria-labelledby="giftChooseTitle">
                                    <?php foreach ($gifts as $gift): ?>
                                        <?php $look = cbs_gift_look($gift['type']); ?>
                                        <label class="gs-pick-item">
                                            <input type="radio" name="gift_id" value="<?= esc($gift['id'], 'attr') ?>" required
                                                data-name="<?= esc($gift['name'], 'attr') ?>" data-price="<?= esc((float) $gift['price'], 'attr') ?>"
                                                data-currency="<?= esc($gift['currency'], 'attr') ?>" data-type="<?= esc($gift['type'], 'attr') ?>"
                                                <?= $oldGift === (string) $gift['id'] ? 'checked' : '' ?>>
                                            <span class="ck-art ck-art--<?= esc($look['tone'], 'attr') ?>" aria-hidden="true"><?= cbs_icon_svg($look['icon']) ?></span>
                                            <span>
                                                <strong><?= esc($gift['name']) ?></strong>
                                                <small><?= cbs_money((float) $gift['price'], $gift['currency']) ?> &middot; <?= esc($look['label']) ?><?= ! empty($gift['vendor_name']) ? ' · via ' . esc($gift['vendor_name']) : '' ?></small>
                                            </span>
                                            <span class="ck-tick" aria-hidden="true"><?= $tick ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </section>

                            <section class="ck-panel" aria-labelledby="giftWhoTitle">
                                <div class="ck-panel-head">
                                    <span class="ck-num" aria-hidden="true">2</span>
                                    <div>
                                        <h2 id="giftWhoTitle">Who's it from, and for?</h2>
                                        <p>We'll confirm by SMS to your phone.</p>
                                    </div>
                                </div>
                                <div class="ck-grid-2">
                                    <div class="ck-field">
                                        <label class="ck-label" for="giftSender">Your name</label>
                                        <input type="text" name="sender_name" id="giftSender" class="ck-input" required maxlength="150" autocomplete="name" value="<?= esc((string) old('sender_name'), 'attr') ?>">
                                    </div>
                                    <div class="ck-field">
                                        <label class="ck-label" for="giftSenderPhone">Your phone</label>
                                        <input type="tel" name="sender_phone" id="giftSenderPhone" class="ck-input" required maxlength="20" autocomplete="tel" inputmode="tel" value="<?= esc((string) old('sender_phone'), 'attr') ?>">
                                    </div>
                                    <div class="ck-field">
                                        <label class="ck-label" for="giftRecipient">Recipient's name</label>
                                        <input type="text" name="recipient_name" id="giftRecipient" class="ck-input" required maxlength="150" value="<?= esc((string) old('recipient_name'), 'attr') ?>">
                                    </div>
                                    <div class="ck-field">
                                        <label class="ck-label" for="giftRecipientPhone">Recipient's phone <span class="ck-optional">(for airtime and shout-outs)</span></label>
                                        <input type="tel" name="recipient_phone" id="giftRecipientPhone" class="ck-input" maxlength="20" inputmode="tel" value="<?= esc((string) old('recipient_phone'), 'attr') ?>">
                                    </div>
                                </div>
                                <div class="ck-field">
                                    <label class="ck-label" for="giftQuantity">Quantity</label>
                                    <div class="gc-qty" data-qty>
                                        <button type="button" data-qty-step="-1" aria-label="One fewer">&minus;</button>
                                        <input type="number" name="quantity" id="giftQuantity" inputmode="numeric" min="1" max="99" value="<?= esc((string) (old('quantity') ?? 1), 'attr') ?>">
                                        <button type="button" data-qty-step="1" aria-label="One more">+</button>
                                    </div>
                                </div>
                                <div class="ck-field">
                                    <label class="ck-label" for="deliveryDetailsInput" id="deliveryDetailsLabel">Delivery details <span class="ck-optional">(optional)</span></label>
                                    <textarea name="delivery_details" id="deliveryDetailsInput" class="ck-textarea" rows="2"
                                        placeholder="For a physical gift: the delivery address. For airtime or e-vouchers: usually not needed."><?= esc((string) old('delivery_details')) ?></textarea>
                                </div>
                            </section>
                        </div>

                        <aside class="ck-aside">
                            <div class="ck-summary ck-summary--review">
                                <div class="ck-summary-head"><span class="ck-lampdot" aria-hidden="true"></span><h2>Your gift</h2></div>
                                <div class="ck-summary-body">
                                    <div class="ck-sum-row"><span>Gift</span><span id="giftSumName">Not chosen yet</span></div>
                                    <div class="ck-sum-row"><span>Quantity</span><span id="giftSumQty">1</span></div>
                                    <div class="ck-sum-total" aria-live="polite"><span>Total</span><strong id="giftSumTotal">&mdash;</strong></div>
                                    <button type="submit" class="ck-btn ck-btn--gold ck-btn--block ck-btn--lg" style="margin-top:1.25rem">Continue to payment</button>
                                    <ul class="ck-trust">
                                        <li><?= cbs_icon_svg('check', 1) ?> Pay by Mobile Money</li>
                                        <li><?= cbs_icon_svg('check', 1) ?> Follow it with your reference</li>
                                    </ul>
                                </div>
                            </div>
                        </aside>
                    </form>
                </div>
            </details>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc($asset('assets/js/site.js')) ?>" defer></script>
<script>
// The send-on-its-own form: the running total, and the delivery field's label (a physical gift needs an address,
// a digital one usually doesn't). A card's "or send it on its own" opens the form at that gift.
(function () {
    var form = document.getElementById('giftForm');
    if (!form) { return; }
    var qty = document.getElementById('giftQuantity');
    var label = document.getElementById('deliveryDetailsLabel');
    var box = document.getElementById('deliveryDetailsInput');
    var send = document.getElementById('send');

    function update() {
        var gift = form.querySelector('input[name="gift_id"]:checked');
        var n = Math.max(1, parseInt(qty.value, 10) || 1);
        document.getElementById('giftSumQty').textContent = String(n);
        if (!gift) { return; }
        document.getElementById('giftSumName').textContent = gift.dataset.name;
        document.getElementById('giftSumTotal').textContent = gift.dataset.currency + ' ' + Math.round(parseFloat(gift.dataset.price) * n).toLocaleString('en-US');
        var physical = gift.dataset.type === 'physical';
        label.innerHTML = physical ? 'Delivery address' : 'Delivery details <span class="ck-optional">(optional)</span>';
        box.required = physical;
        box.placeholder = physical ? 'Street or area, nearest landmark, and the best time to deliver.' : 'Only needed if this gift requires extra delivery info.';
    }

    form.addEventListener('change', update);
    qty.addEventListener('input', update);
    update();

    // Same-page links to #send (the cards' "or send it on its own"): pick that gift and open the form.
    document.addEventListener('click', function (event) {
        var link = event.target.closest('a.gc-alt');
        if (!link || !send) { return; }
        var url = new URL(link.href, window.location.href);
        var id = url.searchParams.get('gift');
        var radio = id ? form.querySelector('input[name="gift_id"][value="' + id.replace(/\D/g, '') + '"]') : null;
        if (!radio) { return; }
        event.preventDefault();
        radio.checked = true;
        send.open = true;
        update();
        send.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
        document.getElementById('giftSender').focus({ preventScroll: true });
    });
})();
</script>
<?= $this->endSection() ?>
