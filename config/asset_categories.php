<?php

/*
|--------------------------------------------------------------------------
| Installation categories (ADR 0008)
|--------------------------------------------------------------------------
|
| The platform-wide list of categories and their extra fields. Synced into the database by
| `php artisan assets:sync-categories` (also run by a migration). Adding a category or a field
| needs no schema change. Never remove or rename a field_key that is in use: stored values are
| keyed by it. A category that is no longer offered gets 'active' => false.
|
| Field types: text, integer, decimal, select (with 'options'), boolean, date.
| These are descriptive fields only: no legal maintenance frequencies here (CLAUDE.md).
|
*/

return [
    'boiler' => [
        'name' => 'Verwarmingsketel',
        'fields' => [
            'fuel' => ['label' => 'Brandstof', 'type' => 'select', 'options' => ['Aardgas', 'Stookolie', 'Propaan', 'Pellets', 'Hout', 'Elektrisch']],
            'power_kw' => ['label' => 'Vermogen', 'type' => 'decimal', 'unit' => 'kW', 'min' => 0.1, 'max' => 2000],
            'condensing' => ['label' => 'Condensatieketel', 'type' => 'boolean'],
        ],
    ],
    'heat_pump' => [
        'name' => 'Warmtepomp',
        'fields' => [
            'heat_pump_type' => ['label' => 'Type', 'type' => 'select', 'options' => ['Lucht-water', 'Lucht-lucht', 'Bodem-water', 'Water-water', 'Hybride']],
            'power_kw' => ['label' => 'Vermogen', 'type' => 'decimal', 'unit' => 'kW', 'min' => 0.1, 'max' => 2000],
            'refrigerant' => ['label' => 'Koudemiddel', 'type' => 'text'],
        ],
    ],
    'water_heater' => [
        'name' => 'Boiler / warmwater',
        'fields' => [
            'volume_l' => ['label' => 'Inhoud', 'type' => 'integer', 'unit' => 'liter', 'min' => 1, 'max' => 10000],
            'energy_source' => ['label' => 'Energiebron', 'type' => 'select', 'options' => ['Elektrisch', 'Aardgas', 'Warmtepomp', 'Zonneboiler', 'Gekoppeld aan ketel']],
        ],
    ],
    'solar_panels' => [
        'name' => 'Zonnepanelen',
        'fields' => [
            'panel_count' => ['label' => 'Aantal panelen', 'type' => 'integer', 'min' => 1, 'max' => 10000],
            'peak_power_kwp' => ['label' => 'Piekvermogen', 'type' => 'decimal', 'unit' => 'kWp', 'min' => 0.1, 'max' => 10000],
            'orientation' => ['label' => 'Oriëntatie', 'type' => 'select', 'options' => ['Zuid', 'Oost-West', 'Oost', 'West', 'Noord', 'Plat dak']],
        ],
    ],
    'inverter' => [
        'name' => 'Omvormer',
        'fields' => [
            'power_kw' => ['label' => 'Vermogen', 'type' => 'decimal', 'unit' => 'kW', 'min' => 0.1, 'max' => 2000],
            'phases' => ['label' => 'Aansluiting', 'type' => 'select', 'options' => ['Eenfasig', 'Driefasig']],
        ],
    ],
    'home_battery' => [
        'name' => 'Thuisbatterij',
        'fields' => [
            'capacity_kwh' => ['label' => 'Capaciteit', 'type' => 'decimal', 'unit' => 'kWh', 'min' => 0.1, 'max' => 10000],
        ],
    ],
    'ev_charger' => [
        'name' => 'Laadpaal',
        'fields' => [
            'power_kw' => ['label' => 'Laadvermogen', 'type' => 'decimal', 'unit' => 'kW', 'min' => 0.1, 'max' => 2000],
            'charge_points' => ['label' => 'Aantal laadpunten', 'type' => 'integer', 'min' => 1, 'max' => 100],
            'smart_charging' => ['label' => 'Slim laden', 'type' => 'boolean'],
        ],
    ],
    'ventilation' => [
        'name' => 'Ventilatie',
        'fields' => [
            'system' => ['label' => 'Systeem', 'type' => 'select', 'options' => ['A', 'B', 'C', 'C+', 'D']],
            'heat_recovery' => ['label' => 'Warmteterugwinning', 'type' => 'boolean'],
        ],
    ],
    'air_conditioning' => [
        'name' => 'Airconditioning',
        'fields' => [
            'power_kw' => ['label' => 'Koelvermogen', 'type' => 'decimal', 'unit' => 'kW', 'min' => 0.1, 'max' => 2000],
            'indoor_units' => ['label' => 'Aantal binnenunits', 'type' => 'integer', 'min' => 1, 'max' => 100],
        ],
    ],
    'security_system' => [
        'name' => 'Beveiligingssysteem',
        'fields' => [
            'monitored' => ['label' => 'Gekoppeld aan meldkamer', 'type' => 'boolean'],
        ],
    ],
    'other' => [
        'name' => 'Andere installatie',
        'fields' => [],
    ],
];
