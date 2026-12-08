<?php

namespace App\Controllers;

use App\Libraries\GiftCart;
use App\Models\GiftModel;
use App\Models\GiftVendorModel;
use App\Models\GiftOrderModel;
use App\Services\GiftOrderService;
use App\Services\PaymentService;

/**
 * Public "Send a Gift" flow — standalone digital/vendor gift ordering,
 * separate from (but optionally attachable to) a greeting booking.
 */
class GiftOrderController extends BaseController
{
    protected GiftModel $giftModel;
    protected GiftOrderService $giftOrderService;
    protected PaymentService $paymentService;

    public function __construct()
    {
        $this->giftModel        = new GiftModel();
        $this->giftOrderService = new GiftOrderService();
        $this->paymentService   = new PaymentService();
    }

    /**
     * The gift shop (homepage "Send a Gift" lands here): our gifts and every vendor's in one grid. Our own, and
     * vendor gifts paid through us, can be added to a greeting or sent on their own with the form at the bottom;
     * gifts from a partner shop with its own checkout (Katale) go in the gift cart and are paid on the shop's page.
     * Optional ?booking_id= sends one of our gifts with a greeting already made instead.
     */
    public function index()
    {
        $hosted   = [];
        $standard = [];

        foreach ($this->giftModel->active() as $gift) {
            $isVendor = $gift['source'] === GiftModel::SOURCE_VENDOR;

            // A switched-off vendor's gifts are not for sale, here or anywhere else.
            if ($isVendor && (int) ($gift['vendor_active'] ?? 1) !== 1) {
                continue;
            }

            if ($isVendor && in_array($gift['vendor_driver'] ?? '', GiftVendorModel::HOSTED_DRIVERS, true)) {
                $hosted[] = $gift + ['hosted' => true];
            } else {
                $standard[] = $gift + ['hosted' => false];
            }
        }

        $bookingId = $this->request->getGet('booking_id');

        return ui_view('gifts/catalog', [
            // Every gift for the grid, ours and the partner shop's taking turns, cheapest first in each.
            'shopGifts'   => $this->interleave($standard, $hosted),
            // Ours only, for the "send it on its own" form (partner-shop gifts are never ordered through it).
            'gifts'       => $standard,
            'hostedGifts' => $hosted,
            'cartCount'   => (new GiftCart())->count(),
            'bookingId'   => is_string($bookingId) && ctype_digit($bookingId) && (int) $bookingId > 0 ? (int) $bookingId : null,
        ]);
    }

    /**
     * Two lists into one, taking turns, each cheapest first: the grid reads as one mixed catalogue rather than ours
     * followed by the shop's.
     *
     * @param array<int, array<string, mixed>> $first
     * @param array<int, array<string, mixed>> $second
     *
     * @return array<int, array<string, mixed>>
     */
    protected function interleave(array $first, array $second): array
    {
        $cheapestFirst = static fn (array $a, array $b): int => (float) $a['price'] <=> (float) $b['price'];

        usort($first, $cheapestFirst);
        usort($second, $cheapestFirst);

        $mixed = [];

        while ($first !== [] || $second !== []) {
            if ($first !== []) {
                $mixed[] = array_shift($first);
            }
            if ($second !== []) {
                $mixed[] = array_shift($second);
            }
        }

        return $mixed;
    }

    public function store()
    {
        $rules = [
            'gift_id'          => 'required|is_natural_no_zero',
            'sender_name'      => 'required|max_length[150]',
            'sender_phone'     => 'required|max_length[20]',
            'recipient_name'   => 'required|max_length[150]',
            'recipient_phone'  => 'permit_empty|max_length[20]',
            'delivery_details' => 'permit_empty',
            'quantity'         => 'permit_empty|is_natural_no_zero',
            'booking_id'       => 'permit_empty|is_natural_no_zero',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $input = $this->request->getPost([
            'gift_id', 'sender_name', 'sender_phone', 'recipient_name',
            'recipient_phone', 'delivery_details', 'quantity',
        ]);

        $bookingId = $this->request->getPost('booking_id');
        $bookingId = $bookingId !== null && $bookingId !== '' ? (int) $bookingId : null;

        $result = $this->giftOrderService->createOrder($input, $bookingId);

        if (! $result['success']) {
            return redirect()->back()->withInput()->with('toastr_error', $result['message']);
        }

        return redirect()->to(site_url('gifts/' . $result['giftOrder']['id'] . '/pay'));
    }

    public function pay(int $giftOrderId)
    {
        $giftOrder = (new GiftOrderModel())->find($giftOrderId);

        if ($giftOrder === null) {
            return redirect()->to(site_url('gifts'))->with('toastr_error', 'Gift order not found.');
        }

        // A gift chosen inside a greeting's form is paid for in that greeting's payment, never on its own:
        // a second payment here would charge for it twice.
        if ((int) ($giftOrder['bundled_with_booking'] ?? 0) === 1 && ! empty($giftOrder['booking_id'])) {
            return redirect()->to(site_url('booking/' . $giftOrder['booking_id'] . '/pay'));
        }

        // Only start a payment for an order that is waiting to be paid.
        if ($giftOrder['status'] !== GiftOrderModel::STATUS_PENDING_PAYMENT) {
            return redirect()->to(site_url('gifts/' . $giftOrderId . '/confirmation'));
        }

        $result = $this->paymentService->initiateForGiftOrder($giftOrder);

        return ui_view('gifts/pay', [
            'giftOrder' => $giftOrder,
            'result'    => $result,
            'payments'  => config('Payments'),
            'contact'   => config('CbsRadio'),
        ]);
    }

    public function confirmation(int $giftOrderId)
    {
        $giftOrder = (new GiftOrderModel())->find($giftOrderId);

        if ($giftOrder === null) {
            return redirect()->to(site_url('gifts'))->with('toastr_error', 'Gift order not found.');
        }

        return ui_view('gifts/confirmation', ['giftOrder' => $giftOrder]);
    }
}
