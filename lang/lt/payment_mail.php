<?php

// Mokėjimo nuorodos ir užsakymo mokėjimo priminimo laiškai. Čia niekada nevardinti mokėjimo paslaugų teikėjo.
return [
    'greeting' => 'Sveiki,',
    'amount' => 'Suma',
    'order' => 'Užsakymas',
    'pay_by' => 'Sumokėti iki',
    'footer' => 'Turite klausimų? Atsakykite į šį laišką arba rašykite :email.',
    'secure_note' => 'Būsite nukreipti į mūsų saugaus mokėjimo puslapį. Priimame korteles, „Apple Pay“, „Google Pay“ ir mokėjimą per banką.',

    'link_subject' => ':description — saugi mokėjimo nuoroda (:site)',
    'link_default_description' => 'Mokėjimo prašymas',
    'link_eyebrow' => 'Mokėjimo prašymas',
    'link_headline' => 'Jūsų mokėjimo nuoroda',
    'link_body' => 'Spauskite mygtuką žemiau ir sumokėkite **:amount** už „:description“.',
    'link_button' => 'Mokėti :amount',
    'link_valid' => 'Ši nuoroda galioja iki :date.',

    'reminder_subject' => 'Priminimas: užsakymas :order_number laukia apmokėjimo',
    'reminder_eyebrow' => 'Mokėjimo priminimas',
    'reminder_headline' => 'Jūsų užsakymas laukia apmokėjimo',
    'reminder_greeting' => 'Sveiki, :name,',
    'reminder_body_online' => 'Jūsų užsakymas **:order_number** dar nesumokėtas ir bus automatiškai atšauktas :deadline. Užbaikite mokėjimą, kad jį išsaugotumėte.',
    'reminder_body_bank' => 'Dar negavome banko pavedimo už jūsų užsakymą **:order_number**. Jei mokėjimas neatkeliaus, jis bus automatiškai atšauktas :deadline.',
    'reminder_button' => 'Mokėti dabar',
    'reminder_ignore' => 'Jei jau sumokėjote, ignoruokite šį laišką – pavedimui nukeliauti gali prireikti šiek tiek laiko.',

    'account_holder' => 'Sąskaitos savininkas',
    'iban' => 'IBAN',
    'bic' => 'BIC / SWIFT',
    'bank_name' => 'Bankas',
    'reference' => 'Mokėjimo paskirtis',
    'reference_note' => 'Nurodykite mokėjimo paskirtį tiksliai, kad galėtume susieti jūsų pavedimą su užsakymu.',
];
