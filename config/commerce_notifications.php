<?php
return [
    'enabled'=>(bool)env('COMMERCE_NOTIFICATIONS_ENABLED',false),
    'otp_key'=>env('COMMERCE_OTP_KEY'),
    'test_phones'=>array_values(array_filter(array_map('trim',explode(',',(string)env('COMMERCE_TEST_PHONES',''))))),
    'test_emails'=>array_values(array_filter(array_map('trim',explode(',',(string)env('COMMERCE_TEST_EMAILS',''))))),
    'ops_email'=>env('COMMERCE_OPS_EMAIL'),
    'twilio'=>[
        'sid'=>env('TWILIO_ACCOUNT_SID'),'token'=>env('TWILIO_AUTH_TOKEN'),'sms_from'=>env('TWILIO_SMS_FROM'),
        'whatsapp_from'=>env('TWILIO_WHATSAPP_FROM'),'callback'=>env('TWILIO_STATUS_CALLBACK_URL'),
        'templates'=>[
            'receipt'=>['en'=>env('TWILIO_RECEIPT_CONTENT_SID_EN'),'hi'=>env('TWILIO_RECEIPT_CONTENT_SID_HI'),'fr'=>env('TWILIO_RECEIPT_CONTENT_SID_FR')],
            'shipment_notice'=>['en'=>env('TWILIO_SHIPMENT_CONTENT_SID_EN'),'hi'=>env('TWILIO_SHIPMENT_CONTENT_SID_HI'),'fr'=>env('TWILIO_SHIPMENT_CONTENT_SID_FR')],
        ],
    ],
];
