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
    'account_delete' => [
        'platform_admin' => 'A platform administrator account cannot be deleted. Ask another administrator to remove your access first.',
        'open_loan' => 'You still have a loan to repay. Repay it with your group, then delete your account.',
        'done' => 'Your account has been deleted.',
    ],
    'password' => [
        'current_wrong' => 'The current password is not correct.',
        'different' => 'Choose a password you have not used just now.',
    ],
    'loan' => [
        'outside_limits' => 'The amount is outside this product\'s limits.',
        'no_range' => 'No loan range covers this amount.',
        'duration_required' => 'The duration is required.',
        'duration_between' => 'The duration must be between :min and :max months.',
        'above_savings' => 'The amount is more than :multiplier times the member\'s savings (:limit).',
        'open_loan' => 'This member already has a loan or an application in progress.',
        'enter_duration' => 'Enter the duration.',
        'own_guarantee' => 'A member cannot guarantee their own loan.',
    ],
    'inactive' => 'Your account is inactive. Please contact support.',
];
