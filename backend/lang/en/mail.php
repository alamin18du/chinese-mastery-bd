<?php

return [
    'verify' => ['subject' => 'Confirm your email address', 'line' => 'Press the button to confirm your email and start learning. The link works for 60 minutes.', 'button' => 'Confirm email', 'ignore' => 'If you did not create an account, you can ignore this message.'],
    'reset' => ['subject' => 'Reset your password', 'line' => 'Press the button to choose a new password. The link works for 60 minutes.', 'button' => 'Choose a new password', 'ignore' => 'If you did not ask for this, your password stays the same.'],
    'receipt' => ['subject' => 'Payment received: :invoice', 'line' => 'We received :amount for the :plan plan.', 'until' => 'Your access runs until :date.', 'button' => 'View receipt'],
    'expiring' => ['subject' => 'Your :plan plan ends on :date', 'line' => 'Your plan does not renew by itself and nothing will be charged. Renew it if you want to keep full access.', 'button' => 'Renew plan'],
];
