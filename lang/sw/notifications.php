<?php

/**
 * What the mobile app is told. Each key has a title and a body.
 */
return [
    'contribution_approved' => [
        'title' => 'Mchango umethibitishwa',
        'body' => 'Mchango wako wa :amount katika :group umethibitishwa.',
    ],
    'loan_approved' => [
        'title' => 'Ombi la mkopo limekubaliwa',
        'body' => 'Ombi lako :number la :amount katika :group limekubaliwa.',
    ],
    'loan_rejected' => [
        'title' => 'Ombi la mkopo limekataliwa',
        'body' => 'Ombi lako :number katika :group limekataliwa.',
    ],
    'guarantor_requested' => [
        'title' => 'Ombi la kudhamini',
        'body' => ':borrower anakuomba umdhamini mkopo wa :amount katika :group.',
    ],
    'share_out_posted' => [
        'title' => 'Mgawo umetangazwa',
        'body' => 'Mgawo wa :cycle katika :group umetangazwa. Unapokea :amount.',
    ],
    'installment_due' => [
        'title' => 'Kumbusho la malipo ya mkopo',
        'body' => 'Malipo ya :amount ya mkopo :loan yanaisha tarehe :date.',
    ],
    'installment_due_today' => [
        'title' => 'Malipo ya mkopo yanaisha leo',
        'body' => 'Malipo ya :amount ya mkopo :loan yanaisha leo.',
    ],
];
