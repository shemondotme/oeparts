<?php

// Payment-link and order-payment-reminder emails. Never name the payment provider here.
return [
    'greeting' => 'Hello,',
    'amount' => 'Amount',
    'order' => 'Order',
    'pay_by' => 'Pay by',
    'footer' => 'Questions? Reply to this email or write to :email.',
    'secure_note' => 'You will be taken to our secure payment page. Cards, Apple Pay, Google Pay and bank payment are accepted.',

    'link_subject' => ':description — secure payment link (:site)',
    'link_default_description' => 'Payment request',
    'link_eyebrow' => 'Payment request',
    'link_headline' => 'Your payment link',
    'link_body' => 'Please use the button below to pay **:amount** for “:description”.',
    'link_button' => 'Pay :amount',
    'link_valid' => 'This link is valid until :date.',

    'reminder_subject' => 'Reminder: order :order_number is waiting for payment',
    'reminder_eyebrow' => 'Payment reminder',
    'reminder_headline' => 'Your order is waiting for payment',
    'reminder_greeting' => 'Hello :name,',
    'reminder_body_online' => 'Your order **:order_number** has not been paid yet and will be cancelled automatically on :deadline. Please complete the payment to keep it.',
    'reminder_body_bank' => 'We have not yet received the bank transfer for your order **:order_number**. It will be cancelled automatically on :deadline unless the payment arrives.',
    'reminder_button' => 'Pay now',
    'reminder_ignore' => 'If you have already paid, please ignore this message — a transfer can take a little while to arrive.',

    'account_holder' => 'Account holder',
    'iban' => 'IBAN',
    'bic' => 'BIC / SWIFT',
    'bank_name' => 'Bank',
    'reference' => 'Payment reference',
    'reference_note' => 'Please quote the payment reference exactly, so we can match your transfer to your order.',
];
