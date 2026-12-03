<?php
// Breed slug => display name. Each breed's write-up lives in pages/breeds/<slug>.php.
const BREEDS = [
    'loshenka'  => 'Loshenka',
    'vasteuro'  => 'Vasteuro',
    'arph'      => 'American Royal Performance Horse',
    'fionnbarr' => 'Fionnbarr',
    'sharnaei'  => "Shar'naei",
    'lyca'      => 'Lyca Mustang',
    'eshei'     => 'Eshei Arabian',
    'dc'        => 'Dungeon Coursers',
];

// How the navbar dropdown groups them (a divider goes between groups).
const BREED_GROUPS = [
    ['loshenka', 'vasteuro', 'arph', 'fionnbarr'],
    ['sharnaei', 'lyca', 'eshei'],
    ['dc'],
];

const SEXES = ['Stallion', 'Mare', 'Gelding', 'Colt', 'Filly'];
