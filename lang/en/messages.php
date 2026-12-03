<?php

/**
 * Texts that are shared by the website and the mobile API, so the API can answer in Swahili while the website stays in English.
 */
return [
    'verification' => [
        'expired' => 'This code has expired. Ask for a new one.',
        'too_many_tries' => 'Too many wrong tries. Ask for a new code.',
        'wrong_left' => 'That code is not right. You have :left try left.|That code is not right. You have :left tries left.',
        'wrong_ask_new' => 'That code is not right. Ask for a new code.',
        'wait' => 'Please wait :seconds seconds before asking for another code.',
        'too_many_codes' => 'Too many codes were sent. Please try again in an hour.',
        'sms' => ':name code: :code. It is valid for :minutes minutes. Do not share it with anyone.',
        'sms_log' => ':name code: ****** (verification)',
        'invalid_number' => 'That phone number cannot receive SMS. Check it and try again.',
        'send_failed' => 'We could not send the code right now. Please try again in a few minutes.',
        'phone_required' => 'Verify your phone number first.',
    ],
    'phone_format' => 'Enter a valid Tanzanian mobile number, for example 0712345678 or +255712345678.',
    'password' => [
        'current_wrong' => 'The current password is not correct.',
        'different' => 'Choose a password you have not used just now.',
    ],
    'inactive' => 'Your account is inactive. Please contact support.',
];
