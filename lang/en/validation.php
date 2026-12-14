<?php

return [
    'required' => 'The :attribute field is required.',
    'email' => 'The :attribute must be a valid email address.',
    'numeric' => 'The :attribute must be a number.',
    'integer' => 'The :attribute must be a whole number.',
    'min' => ['string' => 'The :attribute must be at least :min characters.', 'numeric' => 'The :attribute must be at least :min.'],
    'max' => ['string' => 'The :attribute must not exceed :max characters.', 'numeric' => 'The :attribute must not exceed :max.'],
    'unique' => 'The :attribute has already been taken.',
    'confirmed' => 'The :attribute confirmation does not match.',
    'in' => 'The selected :attribute is invalid.',
    'date' => 'The :attribute is not a valid date.',
    'current_password' => 'The current password is incorrect.',
    'attributes' => [
        'identifier' => 'email or phone',
        'name' => 'name',
        'password' => 'password',
        'current_password' => 'current password',
        'password_confirmation' => 'password confirmation',
        'language' => 'language',
        'density' => 'row density',
    ],
];
