<?php

return [
    'calendar',
    'weekly_overview',
    'tasks',
    'plan',
    'procedures',

    [
        'label' => 'Mój zespół',
        'icon' => 'bi bi-people-fill',
        'items' => [
            'mine_projects',
            'mine_tasks',
            'mine_time_logs',
            'mine_office_hours',
            'mine_employees',
            'mine_assignments',
            'mine_employee_evaluations',
        ],
    ],

    [
        'label' => 'Zasoby',
        'icon' => 'bi bi-boxes',
        'items' => [
            'clients',
            'projects',
            'vehicles',
            'accommodations',
            'companies',
        ],
    ],

    [
        'label' => 'Historia',
        'icon' => 'bi bi-clock-history',
        'items' => [
            'assignments',
            'vehicle_assignments',
            'accommodation_assignments',
            'company_assignments',
            'demands',
            'vehicle_repairs',
        ],
    ],

    [
        'label' => 'Logistyka',
        'icon' => 'bi bi-tools',
        'items' => [
            'locations',
            'warehouses',
            'rotations',
            'return_trips',
            'departures',
            'transfers',
        ],
    ],

    [
        'label' => 'Finanse',
        'icon' => 'bi bi-cash-stack',
        'items' => [
            'dashboard',
            'finance_dashboard',
            'cost_registry',
            'ksef_invoices',
            'bank_transactions',
        ],
    ],

    [
        'label' => 'Kadry',
        'icon' => 'bi bi-briefcase',
        'items' => [
            'employees',
            'recruitment_applications',
            'roles',
            'documents',
            'employee_documents',
        ],
    ],

    [
        'label' => 'Rozliczenia',
        'icon' => 'bi bi-calculator',
        'items' => [
            'payrolls',
            'time_logs',
            'office_profiles',
            'office_leave',
            'adjustments',
            'advances',
            'employee_rates',
        ],
    ],

    [
        'label' => 'Administracja',
        'icon' => 'bi bi-shield-lock',
        'items' => [
            'organization',
            'organization_costs',
            'users',
            'user_roles',
            'system_config',
            'system_actions',
            'pulse',
            'audit_logs',
            'system_changelog',
            'prompt_engine',
        ],
    ],
];
