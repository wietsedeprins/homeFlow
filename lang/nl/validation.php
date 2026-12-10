<?php

/*
 * Dutch validation messages for the rules HomeFlow uses.
 * Rules not listed here fall back to English (APP_FALLBACK_LOCALE).
 */

return [
    'accepted' => ':Attribute moet aanvaard worden.',
    'alpha_dash' => ':Attribute mag alleen letters, cijfers, streepjes en underscores bevatten.',
    'array' => ':Attribute moet een lijst zijn.',
    'boolean' => ':Attribute moet waar of onwaar zijn.',
    'confirmed' => 'De bevestiging van :attribute komt niet overeen.',
    'current_password' => 'Het wachtwoord is onjuist.',
    'date' => ':Attribute is geen geldige datum.',
    'different' => ':Attribute en :other moeten verschillend zijn.',
    'email' => ':Attribute moet een geldig e-mailadres zijn.',
    'enum' => 'De gekozen :attribute is ongeldig.',
    'exists' => 'De gekozen :attribute is ongeldig.',
    'in' => 'De gekozen :attribute is ongeldig.',
    'integer' => ':Attribute moet een geheel getal zijn.',
    'lowercase' => ':Attribute mag alleen kleine letters bevatten.',
    'max' => [
        'array' => ':Attribute mag niet meer dan :max items bevatten.',
        'file' => ':Attribute mag niet groter zijn dan :max kilobytes.',
        'numeric' => ':Attribute mag niet groter zijn dan :max.',
        'string' => ':Attribute mag niet meer dan :max tekens bevatten.',
    ],
    'min' => [
        'array' => ':Attribute moet minstens :min items bevatten.',
        'file' => ':Attribute moet minstens :min kilobytes zijn.',
        'numeric' => ':Attribute moet minstens :min zijn.',
        'string' => ':Attribute moet minstens :min tekens bevatten.',
    ],
    'not_in' => 'De gekozen :attribute is ongeldig.',
    'password' => [
        'letters' => ':Attribute moet minstens één letter bevatten.',
        'mixed' => ':Attribute moet minstens één hoofdletter en één kleine letter bevatten.',
        'numbers' => ':Attribute moet minstens één cijfer bevatten.',
        'symbols' => ':Attribute moet minstens één symbool bevatten.',
        'uncompromised' => 'Dit :attribute komt voor in een datalek. Kies een ander :attribute.',
    ],
    'regex' => 'Het formaat van :attribute is ongeldig.',
    'required' => ':Attribute is verplicht.',
    'size' => [
        'string' => ':Attribute moet :size tekens bevatten.',
    ],
    'string' => ':Attribute moet tekst zijn.',
    'unique' => ':Attribute is al in gebruik.',
    'uuid' => ':Attribute moet een geldige UUID zijn.',

    'attributes' => [
        'name' => 'naam',
        'email' => 'e-mailadres',
        'password' => 'wachtwoord',
        'current_password' => 'huidig wachtwoord',
        'password_confirmation' => 'wachtwoordbevestiging',
        'role' => 'rol',
        'legal_name' => 'juridische naam',
        'vat_number' => 'btw-nummer',
        'country_code' => 'land',
    ],
];
