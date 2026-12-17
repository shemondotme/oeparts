<?php

// Correos del enlace de pago y del recordatorio de pago de pedidos. No nombrar aquí al proveedor de pagos.
return [
    'greeting' => 'Hola,',
    'amount' => 'Importe',
    'order' => 'Pedido',
    'pay_by' => 'Pagar antes del',
    'footer' => '¿Dudas? Responda a este correo o escriba a :email.',
    'secure_note' => 'Le llevaremos a nuestra página de pago segura. Aceptamos tarjetas, Apple Pay, Google Pay y pago bancario.',

    'link_subject' => ':description — enlace de pago seguro (:site)',
    'link_default_description' => 'Solicitud de pago',
    'link_eyebrow' => 'Solicitud de pago',
    'link_headline' => 'Su enlace de pago',
    'link_body' => 'Use el botón de abajo para pagar **:amount** por «:description».',
    'link_button' => 'Pagar :amount',
    'link_valid' => 'Este enlace es válido hasta el :date.',

    'reminder_subject' => 'Recordatorio: el pedido :order_number está pendiente de pago',
    'reminder_eyebrow' => 'Recordatorio de pago',
    'reminder_headline' => 'Su pedido está pendiente de pago',
    'reminder_greeting' => 'Hola :name,',
    'reminder_body_online' => 'Su pedido **:order_number** aún no se ha pagado y se cancelará automáticamente el :deadline. Complete el pago para conservarlo.',
    'reminder_body_bank' => 'Todavía no hemos recibido la transferencia bancaria de su pedido **:order_number**. Se cancelará automáticamente el :deadline si el pago no llega.',
    'reminder_button' => 'Pagar ahora',
    'reminder_ignore' => 'Si ya ha pagado, ignore este mensaje: una transferencia puede tardar un poco en llegar.',

    'account_holder' => 'Titular de la cuenta',
    'iban' => 'IBAN',
    'bic' => 'BIC / SWIFT',
    'bank_name' => 'Banco',
    'reference' => 'Referencia de pago',
    'reference_note' => 'Indique la referencia de pago exactamente, para que podamos asociar su transferencia con su pedido.',
];
