<?php
/**
 * A delivered-gift order (partner-shop checkout), as the visitor follows it: the page they come back to from the
 * shop, and can keep to check on the order later. While a payment is pending it reloads itself every 15 seconds.
 *
 * @var array<string, mixed>             $checkout   the vendor_checkouts row
 * @var list<array<string, mixed>>       $lines      what was ordered
 * @var array<string, mixed>|null        $order      the shop's order, once it has one
 * @var list<array<string, mixed>>       $deliveries the shop's delivery progress per gift
 * @var bool                             $waiting    a payment is pending: the page refreshes itself
 * @var object                           $contact    contactPhone / contactEmail
 */
$this->setVar('lean', true);
$this->setVar('fullTitle', null);
$this->setVar('pageTitle', 'Your gift order');

$asset    = static fn (string $path): string => base_url($path) . (is_file(FCPATH . $path) ? '?v=' . filemtime(FCPATH . $path) : '');
$state    = (string) $checkout['state'];
$isPaid   = $state === 'paid';
$headline = [
    'paid'             => 'Thank you. Your payment was received.',
    'awaiting_payment' => 'Waiting for your payment',
    'in_checkout'      => 'Your checkout is in progress',
    'open'             => 'Your checkout is waiting for you',
    'cancelled'        => 'This order was cancelled',
    'expired'          => 'This checkout has expired',
    'failed'           => 'We could not start this checkout',
    'draft'            => 'Starting your checkout',
][$state] ?? 'Your gift order';
$pill = [
    'paid'      => 'ok',
    'cancelled' => 'stop',
    'failed'    => 'stop',
    'expired'   => 'review',
][$state] ?? 'wait';
$stopped = in_array($state, ['cancelled', 'expired', 'failed'], true);
$lines      = $lines ?? [];
$deliveries = $deliveries ?? [];
?>
<?= $this->extend(ui_layout('public')) ?>

<?= $this->section('head') ?>
<?php if ($waiting): ?>
<meta http-equiv="refresh" content="15">
<?php endif; ?>
<link rel="stylesheet" href="<?= esc($asset('assets/css/site.css')) ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="ck-page">
    <section class="ck-hero">
        <div class="ck-wrap">
            <p class="ck-eyebrow"><?= cbs_icon_svg('truck', 1.1) ?> Delivered gift order</p>
            <h1><?= esc($headline) ?></h1>
            <p class="ck-ref"><?= cbs_icon_svg('check', 1) ?> Reference <code><?= esc($checkout['purchase_reference']) ?></code></p>
        </div>
    </section>

    <div class="ck-wrap ck-lift">
        <div class="ck-split">
            <section class="ck-card ck-card--pad" aria-labelledby="orderStatusTitle">
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:1rem">
                    <h2 id="orderStatusTitle" style="margin:0;font-size:1.25rem">Where your order is</h2>
                    <span class="ck-pill ck-pill--<?= esc($pill, 'attr') ?>"><?= esc(cbs_checkout_state_label($state)) ?></span>
                </div>

                <?php if ($state === 'awaiting_payment' || $state === 'in_checkout'): ?>
                    <div class="ck-waiting">
                        <span class="ck-pulse" aria-hidden="true"><?= cbs_icon_svg('clock', 1.3) ?></span>
                        <p class="ck-hint">If you have already paid, this page updates by itself, so you can stay here. Coming back to this page does not by itself mean a payment went through.</p>
                    </div>
                <?php elseif ($state === 'open' && ! empty($checkout['checkout_url'])): ?>
                    <p class="ck-hint">You have not finished on the shop's page yet.</p>
                    <div class="ck-actions">
                        <a href="<?= esc($checkout['checkout_url'], 'attr') ?>" class="ck-btn ck-btn--gold" rel="noopener">Go to delivery and payment</a>
                    </div>
                <?php elseif ($state === 'expired'): ?>
                    <p class="ck-hint">The checkout link was not used in time. Nothing was charged. Please start again from your cart.</p>
                    <div class="ck-actions"><a href="<?= site_url('gifts/cart') ?>" class="ck-btn ck-btn--gold">Back to your cart</a></div>
                <?php elseif ($state === 'cancelled'): ?>
                    <p class="ck-hint">The shop cancelled this order. If you paid, please contact us with the reference below so we can help.</p>
                <?php elseif ($state === 'failed'): ?>
                    <p class="ck-hint">Nothing was charged. Please try again from your cart.</p>
                    <div class="ck-actions"><a href="<?= site_url('gifts/cart') ?>" class="ck-btn ck-btn--gold">Back to your cart</a></div>
                <?php elseif ($isPaid): ?>
                    <p class="ck-hint">The shop is preparing your gift. You can follow its progress below.</p>
                <?php elseif ($state === 'draft'): ?>
                    <p class="ck-hint">We are setting up your checkout with the shop. This page updates by itself.</p>
                <?php endif; ?>

                <?php if (! empty($checkout['last_error']) && ! $isPaid): ?>
                    <div class="ck-alert ck-alert--info" style="margin-top:1rem">
                        <?= cbs_icon_svg('alert', 1.25) ?>
                        <div>We could not reach the shop just now to update this page. It will try again shortly.</div>
                    </div>
                <?php endif; ?>

                <?php if ($deliveries !== []): ?>
                    <h3 style="margin:1.5rem 0 .5rem;font-size:1.05rem">Delivery</h3>
                    <ul class="ps-deliveries">
                        <?php foreach ($deliveries as $delivery): ?>
                            <li>
                                <span><?= esc($delivery['title'] ?? 'Gift') ?> &times; <?= esc($delivery['quantity'] ?? 1) ?></span>
                                <strong><?= esc(cbs_delivery_state_label((string) ($delivery['state'] ?? 'pending'))) ?></strong>
                                <?php if (! empty($delivery['requested_delivery_at'])): ?>
                                    <small>Arrival requested for <?= esc($delivery['requested_delivery_at']) ?></small>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php elseif (! $stopped && ! $isPaid): ?>
                    <ol class="ck-timeline" style="margin-top:1.5rem">
                        <li data-state="done"><span class="ck-dot"><?= cbs_icon_svg('check', .9) ?></span><div><strong>Gifts chosen</strong><span>Your cart went to the shop.</span></div></li>
                        <li data-state="current"><span class="ck-dot"><?= cbs_icon_svg('clock', .9) ?></span><div><strong>Delivery and payment</strong><span>On the shop's secure page.</span></div></li>
                        <li><span class="ck-dot"><?= cbs_icon_svg('truck', .9) ?></span><div><strong>On its way</strong><span>Follow it here once paid.</span></div></li>
                    </ol>
                <?php endif; ?>
            </section>

            <aside class="ck-summary ck-summary--review">
                <div class="ck-summary-head"><span class="ck-lampdot" aria-hidden="true"></span><h2>Your order</h2></div>
                <div class="ck-summary-body">
                    <ul class="ck-sum-gifts">
                        <?php foreach ($lines as $line): ?>
                            <li><span><?= esc($line['title'] ?? 'Gift') ?></span><span>&times; <?= esc($line['quantity'] ?? 1) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="ck-sum-row" style="margin-top:.5rem"><span>Our reference</span><span><?= esc($checkout['purchase_reference']) ?></span></div>
                    <?php if (! empty($checkout['vendor_reference'])): ?>
                        <div class="ck-sum-row"><span>Shop's reference</span><span><?= esc($checkout['vendor_reference']) ?></span></div>
                    <?php endif; ?>
                    <div class="ck-sum-total">
                        <?php if ($checkout['final_amount'] !== null): ?>
                            <span>Total</span><strong><?= cbs_money_decimal((float) $checkout['final_amount'], $checkout['currency']) ?></strong>
                        <?php else: ?>
                            <span>Estimated total</span><strong><?= cbs_money((float) $checkout['estimate_total'], $checkout['currency']) ?></strong>
                        <?php endif; ?>
                    </div>
                    <?php if ($checkout['final_amount'] === null): ?>
                        <p class="ck-hint" style="margin-top:.5rem">The shop sets the final price.</p>
                    <?php endif; ?>
                    <p class="ck-hint" style="margin-top:1rem">
                        Keep this page's address to check on your order later.
                        <?php if ($contact->contactPhone !== '' || $contact->contactEmail !== ''): ?>
                            Need help? Contact us<?= $contact->contactPhone !== '' ? ' on ' . esc($contact->contactPhone) : '' ?><?= $contact->contactEmail !== '' ? ' or ' . esc($contact->contactEmail) : '' ?>, with the reference above.
                        <?php endif; ?>
                    </p>
                    <a class="ck-btn ck-btn--line ck-btn--block" style="margin-top:1rem" href="<?= site_url('gifts') ?>">Back to gifts</a>
                </div>
            </aside>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
