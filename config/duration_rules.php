<?php

/*
|--------------------------------------------------------------------------
| Appointment duration rules (UNCONFIRMED PLACEHOLDER VALUES)
|--------------------------------------------------------------------------
| These numbers are placeholders taken from the task brief. They are NOT
| confirmed by the clinic. Please have the clinic confirm every base value,
| modifier and cap before this is used for real scheduling.
|
| A rule is keyed by the exact svc_services.service_name first, then by the
| service category name. Services without a rule fall back to
| svc_services.duration_minutes (the old behaviour).
|
| Structure:
|   base       starting treatment length in minutes
|   cap        maximum treatment length in minutes (clamped)
|   fields     optional UI fields that make sense for this procedure
|   modifiers  additive minutes; "per_extra_*" = minutes for each unit after
|              the first one. Unknown / "not sure" values add 0.
|
| The resolver rounds the total UP to the next 5 minutes and clamps it to
| [base, cap]. The server always recomputes durations; it never trusts a
| duration sent by the browser.
*/

return [
    'services' => [
        'Simple Extraction' => [
            'base' => 40,
            'cap' => 180,
            'fields' => ['tooth_group', 'condition', 'teeth'],
            'modifiers' => [
                'tooth_group' => ['molar' => 10],
                'condition' => ['fractured' => 25],
                'per_extra_teeth' => 20,
            ],
        ],
        'Open Flap Extraction' => [
            'base' => 60,
            'cap' => 180,
            'fields' => ['tooth_group', 'teeth'],
            'modifiers' => [
                'tooth_group' => ['molar' => 15],
                'per_extra_teeth' => 25,
            ],
        ],
        'Erupted Wisdom Tooth Extraction' => [
            'base' => 60,
            'cap' => 180,
            'fields' => ['tooth_group', 'condition'],
            'modifiers' => [
                'condition' => ['fractured' => 20],
            ],
        ],
        'Impacted Wisdom Tooth Extraction' => [
            'base' => 90,
            'cap' => 180,
            'fields' => ['tooth_group', 'condition'],
            'modifiers' => [
                'condition' => ['bony_impacted' => 30],
            ],
        ],
        'Root Canal Therapy' => [
            'base' => 60,
            'cap' => 180,
            'fields' => ['tooth_group', 'canals'],
            'modifiers' => [
                'tooth_group' => ['premolar' => 15, 'molar' => 30],
                'per_extra_canals' => 15,
            ],
        ],
        'Root Canal Retreatment' => [
            'base' => 60,
            'cap' => 180,
            'fields' => ['tooth_group', 'canals'],
            'modifiers' => [
                'tooth_group' => ['premolar' => 15, 'molar' => 30],
                'per_extra_canals' => 15,
            ],
        ],
    ],

    'categories' => [
        'Fillings' => [
            'base' => 30,
            'cap' => 180,
            'fields' => ['tooth_group', 'surfaces'],
            'modifiers' => [
                'tooth_group' => ['molar' => 10],
                'per_extra_surfaces' => 10,
            ],
        ],
        'Crowns & Bridges' => [
            'base' => 60,
            'cap' => 180,
            'fields' => ['units'],
            'modifiers' => [
                'per_extra_units' => 20,
            ],
        ],
        'Veneers' => [
            'base' => 60,
            'cap' => 180,
            'fields' => ['units'],
            'modifiers' => [
                'per_extra_units' => 20,
            ],
        ],
    ],
];
