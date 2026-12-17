<?php

// E-mails du lien de paiement et du rappel de paiement des commandes. Ne jamais nommer ici le prestataire de paiement.
return [
    'greeting' => 'Bonjour,',
    'amount' => 'Montant',
    'order' => 'Commande',
    'pay_by' => 'À payer avant le',
    'footer' => 'Une question ? Répondez à cet e-mail ou écrivez à :email.',
    'secure_note' => 'Vous allez être redirigé vers notre page de paiement sécurisée. Cartes, Apple Pay, Google Pay et paiement bancaire acceptés.',

    'link_subject' => ':description — lien de paiement sécurisé (:site)',
    'link_default_description' => 'Demande de paiement',
    'link_eyebrow' => 'Demande de paiement',
    'link_headline' => 'Votre lien de paiement',
    'link_body' => 'Utilisez le bouton ci-dessous pour payer **:amount** pour « :description ».',
    'link_button' => 'Payer :amount',
    'link_valid' => 'Ce lien est valable jusqu’au :date.',

    'reminder_subject' => 'Rappel : la commande :order_number attend son paiement',
    'reminder_eyebrow' => 'Rappel de paiement',
    'reminder_headline' => 'Votre commande attend son paiement',
    'reminder_greeting' => 'Bonjour :name,',
    'reminder_body_online' => 'Votre commande **:order_number** n’a pas encore été payée et sera annulée automatiquement le :deadline. Finalisez le paiement pour la conserver.',
    'reminder_body_bank' => 'Nous n’avons pas encore reçu le virement bancaire de votre commande **:order_number**. Elle sera annulée automatiquement le :deadline si le paiement n’arrive pas.',
    'reminder_button' => 'Payer maintenant',
    'reminder_ignore' => 'Si vous avez déjà payé, ignorez ce message : un virement peut prendre un peu de temps à arriver.',

    'account_holder' => 'Titulaire du compte',
    'iban' => 'IBAN',
    'bic' => 'BIC / SWIFT',
    'bank_name' => 'Banque',
    'reference' => 'Référence de paiement',
    'reference_note' => 'Indiquez exactement la référence de paiement, afin que nous puissions rattacher votre virement à votre commande.',
];
