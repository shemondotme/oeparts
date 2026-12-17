<?php

// E-Mails zu Zahlungslinks und Zahlungserinnerungen. Den Zahlungsanbieter hier nie nennen.
return [
    'greeting' => 'Guten Tag,',
    'amount' => 'Betrag',
    'order' => 'Bestellung',
    'pay_by' => 'Zahlbar bis',
    'footer' => 'Fragen? Antworten Sie einfach auf diese E-Mail oder schreiben Sie an :email.',
    'secure_note' => 'Sie werden auf unsere sichere Zahlungsseite weitergeleitet. Karten, Apple Pay, Google Pay und Banküberweisung werden akzeptiert.',

    'link_subject' => ':description — sicherer Zahlungslink (:site)',
    'link_default_description' => 'Zahlungsaufforderung',
    'link_eyebrow' => 'Zahlungsaufforderung',
    'link_headline' => 'Ihr Zahlungslink',
    'link_body' => 'Bitte bezahlen Sie **:amount** für „:description“ über die Schaltfläche unten.',
    'link_button' => ':amount bezahlen',
    'link_valid' => 'Dieser Link ist gültig bis :date.',

    'reminder_subject' => 'Erinnerung: Bestellung :order_number wartet auf Zahlung',
    'reminder_eyebrow' => 'Zahlungserinnerung',
    'reminder_headline' => 'Ihre Bestellung wartet auf Zahlung',
    'reminder_greeting' => 'Guten Tag :name,',
    'reminder_body_online' => 'Ihre Bestellung **:order_number** wurde noch nicht bezahlt und wird am :deadline automatisch storniert. Bitte schließen Sie die Zahlung ab, um sie zu behalten.',
    'reminder_body_bank' => 'Die Banküberweisung für Ihre Bestellung **:order_number** ist noch nicht bei uns eingegangen. Sie wird am :deadline automatisch storniert, falls die Zahlung nicht eintrifft.',
    'reminder_button' => 'Jetzt bezahlen',
    'reminder_ignore' => 'Falls Sie bereits bezahlt haben, ignorieren Sie diese Nachricht bitte – eine Überweisung kann etwas dauern.',

    'account_holder' => 'Kontoinhaber',
    'iban' => 'IBAN',
    'bic' => 'BIC / SWIFT',
    'bank_name' => 'Bank',
    'reference' => 'Verwendungszweck',
    'reference_note' => 'Bitte geben Sie den Verwendungszweck genau an, damit wir Ihre Überweisung Ihrer Bestellung zuordnen können.',
];
