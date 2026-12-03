<?php
// Breed slug => display name. Each breed's description is edited by admins on its page
// (stored in the settings table as breed_description:<slug>).
const BREEDS = [
    'loshenka'  => 'Loshenka',
    'vasteuro'  => 'Vasteuro',
    'arph'      => 'American Royal Performance Horse',
    'fionnbarr' => 'Fionnbarr',
    'celtic-warlander' => 'Celtic Warlander',
    'sharnaei'  => "Shar'naei",
    'lyca'      => 'Lyca Mustang',
    'eshei'     => 'Eshei Arabian',
    'dc'        => 'Dungeon Coursers',
];

// How the navbar dropdown groups them (a divider goes between groups).
const BREED_GROUPS = [
    ['loshenka', 'vasteuro', 'arph', 'fionnbarr', 'celtic-warlander'],
    ['sharnaei', 'lyca', 'eshei'],
    ['dc'],
];

const SEXES = ['Stallion', 'Mare', 'Gelding', 'Colt', 'Filly'];
