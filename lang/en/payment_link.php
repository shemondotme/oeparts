<?php

// The customer-facing payment link page (/{lang}/pay/{token}). Never name the payment provider here.
return [
    'title' => 'Secure payment',
    'eyebrow' => 'Secure payment',
    'amount_due' => 'Amount due',
    'valid_until' => 'This link is valid until :date.',
    'pay_now' => 'Pay now',
    'secure_note' => 'You will be taken to our secure payment page. Cards, Apple Pay, Google Pay and bank payment are accepted.',
    'paid_heading' => 'Payment received',
    'paid_note' => 'Thank you — this payment has been received and nothing more is due.',
    'confirming_heading' => 'Thank you',
    'confirming_note' => 'We are confirming your payment. You will receive an email as soon as it is booked.',
    'unavailable_heading' => 'This payment link is no longer valid',
    'unavailable_note' => 'It has expired or been replaced. Please contact us at :email and we will send you a new one.',
    'error_note' => 'The payment page could not be opened. Please try again in a moment, or contact us.',
];
