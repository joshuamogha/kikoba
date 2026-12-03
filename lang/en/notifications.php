<?php

/**
 * What the mobile app is told. Each key has a title and a body.
 */
return [
    'contribution_approved' => [
        'title' => 'Contribution approved',
        'body' => 'Your contribution of :amount in :group has been approved.',
    ],
    'loan_approved' => [
        'title' => 'Loan application approved',
        'body' => 'Your application :number for :amount in :group has been approved.',
    ],
    'loan_rejected' => [
        'title' => 'Loan application rejected',
        'body' => 'Your application :number in :group has been rejected.',
    ],
    'guarantor_requested' => [
        'title' => 'Guarantee request',
        'body' => ':borrower is asking you to guarantee a loan of :amount in :group.',
    ],
    'share_out_posted' => [
        'title' => 'Share-out announced',
        'body' => 'The share-out for :cycle in :group has been announced. You receive :amount.',
    ],
    'installment_due' => [
        'title' => 'Loan payment reminder',
        'body' => 'A payment of :amount on loan :loan is due on :date.',
    ],
    'installment_due_today' => [
        'title' => 'Loan payment due today',
        'body' => 'A payment of :amount on loan :loan is due today.',
    ],
];
