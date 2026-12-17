<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Email Template Translations (English)
    |--------------------------------------------------------------------------
    */

    // ─── Layout ──────────────────────────────────────────────────────────
    'layout' => [
        'tagline' => 'Genuine OEM Parts · European Distributor',
        'footer_line1' => '© :year Oe Parts. All rights reserved.',
        'footer_line2' => 'You received this email because you have an account or placed an order with us.',
        // Fallback subject/header for any mail that doesn't set its own —
        // previously hardcoded English via settings() instead of trans().
        'default_subject' => 'OeParts Notification',
        'header_text' => 'OEPARTS · NOTIFICATION',
        'system_footer' => 'This is an automatic system message from :host, sent to administrators only.',
    ],

    // ─── OTP (One-Time Password) ─────────────────────────────────────────
    'otp' => [
        'subject' => 'Your verification code: :code',
        'title' => 'Verification Code',
        'body' => 'Your one-time verification code is:',
        'expiry' => 'This code will expire in :minutes minutes.',
        'ignore' => 'If you did not request this code, please ignore this email.',
        'warning' => 'This code is valid for a short period. Do not share it with anyone.',
    ],

    // ─── Order Confirmation ──────────────────────────────────────────────
    'order_confirmation' => [
        'est_delivery' => 'Est. delivery',
        'days' => 'Days',
        'product' => 'OEM / Product',
        'invoice_attached' => 'The invoice for this order is attached to this email as a PDF.',
        'download_invoice' => 'Download invoice',
        'subject' => 'Order :order_number confirmed — :site',
        'title' => 'Order Confirmed',
        'greeting' => 'Dear :name,',
        'body' => 'Thank you for your order **:order_number**. We have received it and are processing it now.',
        'estimated_delivery' => 'Estimated delivery: :min – :max business days',
        'order_summary' => 'Order Summary',
        'order_number' => 'Order Number',
        'order_date' => 'Order Date',
        'shipping_method' => 'Shipping Method',
        'shipping_address' => 'Shipping Address',
        'order_items' => 'Items Ordered',
        'quantity' => 'Qty',
        'price' => 'Price',
        'total' => 'Total',
        'subtotal' => 'Subtotal',
        'discount' => 'Discount',
        'shipping' => 'Shipping',
        'handling_fee' => 'Handling Fee',
        'vat' => 'VAT',
        'grand_total' => 'Grand Total',
        'footer' => 'You can view your order details anytime from your account.',
        'view_order' => 'View Order',
        'oversized_notice_heading' => 'Oversized Parts — Shipping Notice',
        'oversized_notice_body' => 'The shipping cost above is a fixed rate for standard-size parcels. If this order includes an oversized or heavy part, the carrier may apply an additional freight surcharge, invoiced to you separately after dispatch.',
        // In-body H2 headline — distinct from 'subject' above (the actual
        // email subject line metadata). Previously hardcoded English via
        // settings() instead of trans().
        'headline' => 'Thank you for your order',
    ],

    // ─── Order Status Update ─────────────────────────────────────────────
    // Sent when a bank-transfer order is placed: received, but NOT yet paid.
    'bank_transfer' => [
        'subject' => 'Order :order_number received — payment instructions — :site',
        'eyebrow' => 'Payment due',
        'headline' => 'Please complete your bank transfer',
        'greeting' => 'Dear :name,',
        'body' => 'We have received your order **:order_number**. It will be processed as soon as your payment reaches us — please transfer the amount below.',
        'amount' => 'Amount',
        'account_holder' => 'Account holder',
        'iban' => 'IBAN',
        'bic' => 'BIC / SWIFT',
        'bank_name' => 'Bank',
        'reference' => 'Payment reference',
        'pay_by' => 'Pay by',
        'reference_note' => 'Please use the payment reference exactly as shown, so we can match your transfer to this order.',
        'expiry_note' => 'Orders that are not paid within :hours hours are cancelled automatically.',
        'footer' => 'We will email you your order confirmation and invoice as soon as the payment has arrived.',
    ],

    'order_status' => [
        'subject' => 'Order :order_number is now :status',
        'title' => 'Order Status Update',
        'body' => 'The status of your order **:order_number** has been updated.',
        'order_number' => 'Order Number',
        'previous_status' => 'Previous Status',
        'new_status' => 'New Status',
        'view_order' => 'View Order',
    ],

    // Used by HTML template (inconsistency with text template)
    'order_status_update' => [
        'eyebrow' => 'Order · Status update',
        'order_heading' => 'Order #:number',
        'current_status' => 'Current status',
        'updated_at' => 'Updated at',
        'support_note' => 'Note from support',
        'view_hint' => 'View full order details and history.',
        'view_button' => 'View order details',
        'status' => [
            'pending' => 'Pending',
            'paid' => 'Paid',
            'processing' => 'Processing',
            'shipped' => 'Shipped',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            'refund_requested' => 'Refund requested',
            'refunded' => 'Refunded',
        ],
        'greeting' => 'Dear :name,',
        'body' => 'The status of your order has been updated.',
        // One line per status — what it means for the customer.
        'body_pending' => 'Your order **:order_number** is waiting for payment.',
        'body_paid' => 'We have received your payment for order **:order_number**. Thank you!',
        'body_processing' => 'Your order **:order_number** is being prepared. We will let you know as soon as it ships.',
        'body_shipped' => 'Your order **:order_number** is on its way to you.',
        'body_delivered' => 'Your order **:order_number** has been delivered. We hope everything is as expected — if anything is wrong, please contact us.',
        'body_cancelled' => 'Your order **:order_number** has been cancelled.',
        'body_cancelled_paid' => 'Your order **:order_number** has been cancelled. Since you had already paid, we will refund the amount to your original payment method — it can take a few business days to appear.',
        'body_refund_requested' => 'We have received your refund request for order **:order_number** and will review it shortly.',
        'body_refunded' => 'Your refund for order **:order_number** has been processed. It can take a few business days to appear on your statement.',
    ],

    'order_invoice' => [
        'subject' => 'Invoice :invoice for order :order_number — :site',
        'title' => 'Invoice',
        'greeting' => 'Dear :name,',
        'body' => 'Please find the invoice for your order **:order_number** attached to this email as a PDF.',
        'invoice_number' => 'Invoice No.',
        'order_number' => 'Order No.',
        'order_total' => 'Order total',
        'questions' => 'If you have any questions about this invoice, reply to this email or write to :email.',
    ],

    // ─── Order Shipped ───────────────────────────────────────────────────
    'order_shipped' => [
        'subject' => 'Your order :order_number has been shipped',
        'title' => 'Order Shipped',
        'greeting' => 'Dear :name,',
        'body' => 'Great news! Your order **:order_number** has been shipped.',
        'carrier' => 'Carrier',
        'tracking_number' => 'Tracking Number',
        'track_package' => 'Track Package',
        'view_order' => 'View Order',
    ],

    // ─── Password Reset ──────────────────────────────────────────────────
    'order_details_changed' => [
        'subject' => 'Your delivery details for order :order_number were updated',
        'label' => 'ORDER · DETAILS UPDATED',
        'title' => 'Your order details were updated',
        'body' => 'The delivery and billing details of your order **:order_number** were updated. Please check that they are correct.',
        'delivery' => 'Delivery address',
        'billing' => 'Billing address',
        'wrong' => 'If anything is wrong, reply to this email and we will correct it before the parcel leaves.',
    ],
    'password_reset' => [
        'subject' => 'Reset your password',
        'headline' => 'Reset Your Password',
        'body' => 'You are receiving this email because we received a password reset request for your account.',
        'cta' => 'Reset Password',
        'expiry_note' => 'This password reset link will expire in :minutes minutes.',
        'fallback_note' => 'If you did not request a password reset, no further action is required.',
    ],

    // ─── Welcome Email ───────────────────────────────────────────────────
    'welcome' => [
        'subject' => 'Welcome to Oe Parts',
        'title' => 'Welcome!',
        'greeting' => 'Dear :name,',
        'body' => 'Welcome to Oe Parts, :name!',
        'body_intro' => 'Your account has been created. You can now browse our catalog of genuine OEM parts, save your favourite parts, and track orders.',
        'body_secondary' => 'Need help finding a part? Our technical team is ready to assist.',
        'cta' => 'Browse Catalog',
        'support_text' => 'If you have any questions, simply reply to this email.',
        // In-body H2 headline — distinct from 'subject' above. Previously
        // hardcoded English via settings() instead of trans().
        'headline' => 'Welcome to OeParts',
        'step1_title' => 'Search by OEM Number',
        'step1_body' => 'Enter any manufacturer part number to find exact matches and cross-references across 27 EU countries.',
        'step2_title' => 'Verify Supplier & Price',
        'step2_body' => 'Compare prices from verified distributors. All parts are guaranteed genuine with full warranty support.',
        'step3_title' => 'Track Your Order',
        'step3_body' => 'Monitor shipment status from dispatch to delivery via your account dashboard.',
    ],

    // ─── Refund Status Update ────────────────────────────────────────────
    'refund_status' => [
        'subject' => 'Refund update for order :order_number',
        'title' => 'Refund Status Update',
        'body' => 'The refund status for your order **:order_number** has been updated.',
        'order_number' => 'Order Number',
        'previous_status' => 'Previous Status',
        'new_status' => 'New Status',
        'view_orders' => 'View Orders',
    ],

    // Used by HTML template (inconsistency with text template)
    'refund_status_update' => [
        'eyebrow' => 'Finance · Refund update',
        'heading' => 'Refund #:id',
        'current_status' => 'Current status',
        'updated_at' => 'Updated at',
        'support_note' => 'Note from support',
        'view_hint' => 'View full refund details and history.',
        'view_button' => 'View refund details',
        'status' => [
            'pending' => 'Pending',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'processed' => 'Processed',
        ],
        'greeting' => 'Dear :name,',
        'body' => 'The refund status for your order has been updated.',
    ],

    // ─── Refund Processed ────────────────────────────────────────────────
    'payment_methods' => [
        'card' => 'Card',
        'bank_transfer' => 'Bank transfer',
        'paysera' => 'Online payment',
    ],

    'customer_fallback' => 'Customer',

    'refund_processed' => [
        'eyebrow' => 'Finance · Refund issued',
        'headline' => 'Your refund has been processed',
        'refund_id' => 'Refund ID',
        'original_order' => 'Original order',
        'date_processed' => 'Date processed',
        'reason' => 'Reason',
        'default_reason' => 'Customer request / Return',
        'amount_heading' => 'Refund amount',
        'total_refund' => 'Total refund',
        'processing_heading' => 'Processing time',
        'view_hint' => 'View the full details of this refund in your account.',
        'view_button' => 'View refund details',
        'subject' => 'Refund processed for order :order_number',
        'title' => 'Refund Processed',
        'greeting' => 'Dear :name,',
        'body' => 'Your refund for order **:order_number** has been processed.',
        'order_number' => 'Order Number',
        'refund_amount' => 'Refund Amount',
        'payment_method' => 'Payment Method',
        'processing_time' => 'Please allow :days business days for the refund to appear on your statement.',
        'view_orders' => 'View Orders',
        'notification_note' => 'You will receive a separate notification once the funds have cleared.',
    ],

    // ─── Abandoned Cart ──────────────────────────────────────────────────
    'abandoned_cart' => [
        'subject' => 'You left parts in your cart',
        'title' => 'Complete Your Order',
        'greeting' => 'Dear :name,',
        'body' => 'You left some genuine OEM parts in your cart. Inventory is not reserved until checkout is complete.',
        'cta' => 'Return to Cart',
        'support_note' => 'Questions about fitment or compatibility? Reply to this email for technical support.',
        'urgency_note' => '⚠ Attention: Prices and availability are subject to change.',
    ],

    // ─── Newsletter Confirmation ─────────────────────────────────────────
    'newsletter_confirm' => [
        'subject' => 'Confirm your newsletter subscription',
        'title' => 'Confirm Your Subscription',
        'body' => 'Thank you for subscribing to our newsletter. Please confirm your email address by clicking the link below.',
        'cta' => 'Confirm Subscription',
        'ignore' => 'If you did not request this subscription, you can safely ignore this email.',
    ],

    // Used by HTML template (inconsistency with text template)
    'newsletter_confirmation' => [
        'greeting' => 'You are one step away from joining the Oe Parts Journal.',
        'body' => 'We send technical updates, new arrival alerts, and industry insights. No spam, no fluff. Just genuine parts intelligence.',
        'expiry' => 'This link will expire in 24 hours.',
    ],

    // ─── Newsletter Campaign — compliance footer (appended server-side) ──
    'newsletter_campaign' => [
        'unsubscribe' => 'Unsubscribe from this newsletter',
    ],

    // ─── Contact Reply ───────────────────────────────────────────────────
    'contact_reply' => [
        'subject' => 'We replied to your inquiry',
        'title' => 'Reply to Your Inquiry',
        'greeting' => 'Dear :name,',
        'intro' => 'We have replied to your inquiry.',
        'original_message' => 'Your original message:',
        'cta' => 'If you have further questions, simply reply to this email.',
    ],

    // ─── Part Inquiry ───────────────────────────────────────────────────
    'part_inquiry' => [
        'subject' => 'New part inquiry: :oem',
        'title' => 'Part Inquiry Received',
        'greeting' => 'Dear :name,',
        'body_intro' => 'Our technical team is reviewing your part inquiry. We will respond with availability, pricing, and cross-reference options within :hours hours.',
    ],

    // ─── Part Inquiry Status Update ──────────────────────────────────────
    'part_inquiry_status' => [
        'subject_sourced' => 'Good news — we sourced your part :oem',
        'subject_unavailable' => 'Update on your part inquiry :oem',
        'sourced_label' => 'SUPPORT · PART SOURCED',
        'unavailable_label' => 'SUPPORT · INQUIRY UPDATE',
        'sourced_title' => 'We found your part',
        'unavailable_title' => 'We could not source this part',
        'sourced_body' => 'We located the part you requested. Our team will contact you shortly with pricing, condition, and delivery options.',
        'unavailable_body' => 'Despite an extensive search of our supplier network, we could not source this part at this time. We will notify you if it becomes available again.',
        'requested_part' => 'REQUESTED PART',
        'inquiry_id' => 'INQUIRY ID',
        'status' => 'STATUS',
    ],
];
