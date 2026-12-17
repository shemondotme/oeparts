<?php

namespace App\Http\Controllers\Frontend;

use App\Enums\PaymentLinkStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentLink;
use App\Services\Payments\PaymentLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * The public side of a payment link: /{lang}/pay/{token}. The token is the proof of entitlement (no login, no
 * session ownership — the customer opens it from an email), so every page here is noindex, not cached and
 * shows nothing personal: an amount, a reference and a status. (The site-wide Referrer-Policy already sends
 * only the origin to another site, so the token never reaches the payment provider.)
 *
 * Opening the page only SHOWS the amount. Paysera is contacted when "Pay" is pressed (a POST), so mail
 * scanners and link previews that fetch the URL never open a payment.
 */
class PaymentLinkController extends Controller
{
    public function __construct(private PaymentLinkService $links) {}

    /** GET — the summary: what is due, and a Pay button; or why the link no longer works. */
    public function show(string $lang, string $token): Response
    {
        $link = $this->resolve($token);

        return $this->page('frontend.pay.show', $link, $lang, $this->statusCode($link));
    }

    /** POST — open the hosted payment page and send the customer there. */
    public function start(string $lang, string $token): RedirectResponse
    {
        $link = $this->resolve($token);

        if (! $link->isUsable()) {
            return redirect()->route('frontend.pay.show', ['lang' => $lang, 'token' => $token]);
        }

        try {
            $attempt = $this->links->begin($link);
        } catch (\Throwable $e) {
            report($e);

            return redirect()
                ->route('frontend.pay.show', ['lang' => $lang, 'token' => $token])
                ->with('pay_error', __('payment_link.error_note'));
        }

        return redirect()->away($attempt->payment_url);
    }

    /** GET — where Paysera sends the customer back to; the callback may still be on its way. */
    public function done(string $lang, string $token): Response
    {
        return $this->page('frontend.pay.done', $this->resolve($token), $lang, 200);
    }

    private function resolve(string $token): PaymentLink
    {
        $link = PaymentLink::findByToken($token);

        abort_if($link === null, 404);

        return $this->links->syncWithPayable($link);
    }

    private function statusCode(PaymentLink $link): int
    {
        return match (true) {
            $link->status === PaymentLinkStatus::Paid => 200,
            $link->isUsable() => 200,
            default => 410, // cancelled or expired: gone
        };
    }

    private function page(string $view, PaymentLink $link, string $lang, int $status): Response
    {
        return response()
            ->view($view, ['link' => $link, 'lang' => $lang], $status)
            ->withHeaders([
                'X-Robots-Tag' => 'noindex, nofollow',
                'Cache-Control' => 'no-store, private',
            ]);
    }
}
