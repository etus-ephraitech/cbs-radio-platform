<?php

namespace App\Controllers;

use App\Libraries\VoiceNoteUploader;
use App\Models\BookingModel;
use App\Models\CategoryModel;
use App\Models\GiftModel;
use App\Models\GiftOrderModel;
use App\Models\MessageTemplateModel;
use App\Models\RateTierModel;
use App\Models\ShowModel;
use App\Services\GreetingCheckoutService;
use App\Services\PaymentService;
use App\Services\SchedulingService;

/**
 * Public booking flow: category -> package -> message/voice note ->
 * gifts (optional) -> sender details and schedule -> one payment. No account
 * required — bookings are guest submissions identified by sender_phone.
 */
class BookingController extends BaseController
{
    protected CategoryModel $categoryModel;
    protected RateTierModel $rateTierModel;
    protected GreetingCheckoutService $checkoutService;
    protected SchedulingService $schedulingService;
    protected PaymentService $paymentService;
    protected VoiceNoteUploader $voiceNoteUploader;

    public function __construct()
    {
        $this->categoryModel     = new CategoryModel();
        $this->rateTierModel     = new RateTierModel();
        $this->checkoutService   = new GreetingCheckoutService();
        $this->schedulingService = new SchedulingService();
        $this->paymentService    = new PaymentService();
        $this->voiceNoteUploader = new VoiceNoteUploader();
    }

    /**
     * Step 1: category grid (homepage "Send a Greeting" quick action
     * lands here). booking?gift=<id> comes from a gift's "Add to a greeting"
     * on the homepage: the visitor picks the occasion, and the gift rides
     * along to the greeting form, already added.
     */
    public function index()
    {
        return ui_view('booking/categories', [
            'categories' => $this->categoryModel->active(),
            'pickedGift' => $this->pickedGift(),
        ]);
    }

    /**
     * Step 2: the greeting form for one category — package, message, gifts,
     * the sender's details and the schedule.
     */
    public function category(string $slug)
    {
        $category = $this->categoryModel->findBySlug($slug);

        // Hidden from the list, so it must not be reachable by typing its address either: the visitor would fill
        // the whole form in and only then be told it is not available.
        if ($category === null || (int) $category['is_active'] !== 1) {
            return redirect()->to(site_url('booking'))->with('toastr_error', 'Category not found.');
        }

        $isoDayOfWeek = (int) date('N', strtotime('today'));
        $gifts        = (new GiftModel())->orderable();

        return ui_view('booking/create', [
            'category'        => $category,
            'rateTiers'       => $this->rateTierModel->forCategory($category['id']),
            'shows'           => $this->schedulingService->showsForDay($isoDayOfWeek),
            // Every active show with the days it runs, so the form can offer the shows on the day the visitor picks.
            'allShows'        => (new ShowModel())->active(),
            'config'          => config('CbsRadio'),
            // Only what the form's script needs; everything is escaped when it is put on the page.
            'templates'       => array_map(
                static fn (array $t): array => ['id' => (int) $t['id'], 'title' => $t['title'], 'language' => $t['language'], 'body' => $t['body']],
                (new MessageTemplateModel())->forCategory((int) $category['id'])
            ),
            // Gifts that can ride along with the greeting and be paid for in the same payment.
            'gifts'           => $gifts,
            // The gift chosen on the homepage (booking/<slug>?gift=<id>), added to the form already; null if none.
            'pickedGift'      => $this->pickedGift($gifts),
            'giftMaxQuantity' => GreetingCheckoutService::MAX_QUANTITY,
            'giftMaxCount'    => GreetingCheckoutService::MAX_GIFTS,
        ]);
    }

    /**
     * Step 3: handle the submitted booking form, including the optional
     * voice note upload.
     */
    public function store()
    {
        $rules = [
            'category_id'           => 'required|is_natural_no_zero',
            'rate_tier_id'          => 'required|is_natural_no_zero',
            'sender_name'           => 'required|max_length[150]',
            'sender_phone'          => 'required|max_length[20]',
            'sender_email'          => 'permit_empty|valid_email',
            'recipient_name'        => 'required|max_length[150]',
            'message_text'          => 'required',
            'show_id'               => 'permit_empty|is_natural_no_zero',
            'scheduled_date'        => 'permit_empty|valid_date[Y-m-d]', // not bare valid_date: it accepts "next friday" and 2026-02-30
            'gift_recipient_phone'  => 'permit_empty|max_length[20]',
            'gift_delivery_details' => 'permit_empty|max_length[1000]',
            // gifts[<id>] = quantity is checked by GreetingCheckoutService, which explains problems in plain words.
            // The voice note is deliberately not validated here: VoiceNoteUploader checks it
            // and explains any problem in plain words (the framework's own wording is not friendly).
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // A greeting can't be read out in the past. (The form's date picker starts at today; this catches the rest.)
        $date = (string) $this->request->getPost('scheduled_date');

        if ($date !== '' && $date < date('Y-m-d')) {
            return redirect()->back()->withInput()->with('errors', ['scheduled_date' => 'Choose today or a later date for your greeting.']);
        }

        // A show without a day would be quietly ignored, and the visitor would think they had booked it.
        if ((string) $this->request->getPost('show_id') !== '' && $date === '') {
            return redirect()->back()->withInput()->with('errors', ['scheduled_date' => 'Choose the day you would like it read on that show.']);
        }

        $input = $this->request->getPost([
            'category_id', 'rate_tier_id', 'sender_name', 'sender_phone',
            'sender_email', 'recipient_name', 'message_text', 'show_id', 'scheduled_date',
        ]);

        $voiceNote = $this->request->getFile('voice_note');

        // The recorder is only offered with a package that includes a voice note, so refuse one sent with another
        // rather than accept audio nobody paid for (and that staff would then have to deal with).
        if ($voiceNote !== null && $voiceNote->getError() !== UPLOAD_ERR_NO_FILE) {
            $tier = (new \App\Models\RateTierModel())->find((int) $input['rate_tier_id']);

            if ($tier !== null && (int) ($tier['includes_voice_note'] ?? 0) !== 1) {
                return redirect()->back()->withInput()->with('toastr_error', 'The ' . $tier['package_level'] . ' package does not include a voice note. Choose a package with a voice note, or remove the recording.');
            }
        }

        // "No file chosen" is fine. Anything else — including an upload PHP itself
        // rejected, such as one over the server's size limit — is checked and
        // reported, rather than being quietly dropped and the booking made without it.
        if ($voiceNote !== null && $voiceNote->getError() !== UPLOAD_ERR_NO_FILE) {
            $clientDuration = $this->request->getPost('voice_note_duration_seconds');
            $clientDuration = is_numeric($clientDuration) ? (int) $clientDuration : null;

            $check = $this->voiceNoteUploader->validate($voiceNote, $clientDuration);

            if (! $check['valid']) {
                return redirect()->back()->withInput()->with('toastr_error', $check['message']);
            }

            $input['voice_note_path']             = $this->voiceNoteUploader->store($voiceNote);
            $input['voice_note_duration_seconds'] = $check['duration']; // measured, when the server can measure it
        }

        $gifts = $this->request->getPost('gifts');

        $result = $this->checkoutService->submit($input, is_array($gifts) ? $gifts : [], [
            'recipient_phone'  => $this->request->getPost('gift_recipient_phone'),
            'delivery_details' => $this->request->getPost('gift_delivery_details'),
        ]);

        if (! $result['success']) {
            // The booking didn't happen, so don't leave its audio file behind.
            if (! empty($input['voice_note_path'])) {
                $this->voiceNoteUploader->delete($input['voice_note_path']);
            }

            return redirect()->back()->withInput()->with('toastr_error', $result['message']);
        }

        return redirect()->to(site_url('booking/' . $result['booking']['id'] . '/pay'));
    }

    /**
     * Step 4: kick off payment for the booking just created.
     */
    public function pay(int $bookingId)
    {
        $booking = (new BookingModel())->find($bookingId);

        if ($booking === null) {
            return redirect()->to(site_url('booking'))->with('toastr_error', 'Booking not found.');
        }

        // Opening this page starts a payment, so only do that for a booking
        // that is actually waiting to be paid — not one that is already paid,
        // approved, aired, or cancelled.
        if ($booking['status'] !== BookingModel::STATUS_PENDING_PAYMENT) {
            return redirect()->to(site_url('booking/' . $bookingId . '/confirmation'));
        }

        $result = $this->paymentService->initiateForBooking($booking);

        return ui_view('booking/pay', [
            'booking'    => $booking,
            'result'     => $result,
            'payments'   => config('Payments'),
            'contact'    => config('CbsRadio'),
            // The gifts chosen with the greeting, and what the one payment covers.
            'giftOrders' => (new GiftOrderModel())->bundledWithBooking($bookingId),
            'total'      => isset($result['payment']['amount']) ? (float) $result['payment']['amount'] : $this->paymentService->totalForBooking($booking),
        ]);
    }

    /**
     * Confirmation / status page, linkable from the SMS confirmation.
     */
    public function confirmation(int $bookingId)
    {
        $booking = (new BookingModel())->find($bookingId);

        if ($booking === null) {
            return redirect()->to(site_url('booking'))->with('toastr_error', 'Booking not found.');
        }

        return ui_view('booking/confirmation', [
            'booking'    => $booking,
            'giftOrders' => (new GiftOrderModel())->bundledWithBooking($bookingId),
        ]);
    }

    /**
     * The gift named by ?gift=<id>, when it can go with a greeting: active, and not one bought through a partner
     * shop's checkout (those have their own cart). Anything else (missing, switched off, a shop gift, not a number)
     * is ignored, and the visitor simply continues without a gift.
     *
     * @param array<int, array<string, mixed>>|null $orderable the orderable gifts, when the caller has them already
     *
     * @return array<string, mixed>|null
     */
    protected function pickedGift(?array $orderable = null): ?array
    {
        $id = (string) $this->request->getGet('gift');

        if ($id === '' || ! ctype_digit($id) || (int) $id < 1) {
            return null;
        }

        foreach ($orderable ?? (new GiftModel())->orderable() as $gift) {
            if ((int) $gift['id'] === (int) $id) {
                return $gift;
            }
        }

        return null;
    }
}
