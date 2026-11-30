<?php

/**
 * Taksonomia kosztów v1 — 2 poziomy (grupa → liść).
 *
 * „Dotyczy” (Vehicle / Project / Accommodation / …) jest poza drzewem —
 * klasyfikacja cash siedzi na bank_transactions (category / concernable_*);
 * cost_entries trzyma kontekst systemowy (legacy / dual-write).
 *
 * Kod liścia: np. transport.fuel.
 */
return [
    'groups' => [
        'transport' => 'Transport',
        'fleet' => 'Flota / serwis',
        'rent' => 'Najmy / lokale',
        'project' => 'Projekt / produkcja',
        'labor' => 'Praca',
        'overhead' => 'Overhead firmowy',
        'other' => 'Inne',
    ],

    'leaves' => [
        'transport.fuel' => ['group' => 'transport', 'label' => 'Paliwo'],
        'transport.ticket' => ['group' => 'transport', 'label' => 'Bilety'],
        'transport.toll' => ['group' => 'transport', 'label' => 'Opłaty drogowe'],
        'transport.other' => ['group' => 'transport', 'label' => 'Inne (parking / bilety parkingowe / …)'],

        'fleet.repair' => ['group' => 'fleet', 'label' => 'Naprawy / serwis'],
        'fleet.inspection' => ['group' => 'fleet', 'label' => 'Przeglądy / badania'],
        'fleet.tires' => ['group' => 'fleet', 'label' => 'Opony'],
        'fleet.insurance' => ['group' => 'fleet', 'label' => 'Ubezpieczenie pojazdu'],
        'fleet.leasing' => ['group' => 'fleet', 'label' => 'Leasing pojazdów'],

        'rent.housing' => ['group' => 'rent', 'label' => 'Czynsz mieszkań'],
        'rent.office' => ['group' => 'rent', 'label' => 'Czynsz biura'],
        'rent.utilities' => ['group' => 'rent', 'label' => 'Media / utrzymanie lokalu'],

        'project.material' => ['group' => 'project', 'label' => 'Materiały'],
        'project.equipment' => ['group' => 'project', 'label' => 'Sprzęt jednorazowy'],
        'project.subcontractor' => ['group' => 'project', 'label' => 'Podwykonawcy'],
        'project.food' => ['group' => 'project', 'label' => 'Wyżywienie / catering'],
        'project.tools' => ['group' => 'project', 'label' => 'Narzędzia'],
        'project.permits' => ['group' => 'project', 'label' => 'Pozwolenia / opłaty'],
        'project.other' => ['group' => 'project', 'label' => 'Inne projektowe'],

        'labor.payroll' => ['group' => 'labor', 'label' => 'Wynagrodzenie'],
        'labor.advance' => ['group' => 'labor', 'label' => 'Zaliczka'],

        'overhead.accounting' => ['group' => 'overhead', 'label' => 'Księgowość / prawnicy'],
        'overhead.software' => ['group' => 'overhead', 'label' => 'Oprogramowanie / licencje'],
        'overhead.marketing' => ['group' => 'overhead', 'label' => 'Marketing'],
        'overhead.hr' => ['group' => 'overhead', 'label' => 'HR / rekrutacja'],
        'overhead.bank' => ['group' => 'overhead', 'label' => 'Bank / prowizje'],
        'overhead.taxes' => ['group' => 'overhead', 'label' => 'Podatki / opłaty publiczne'],
        'overhead.other' => ['group' => 'overhead', 'label' => 'Inne overhead'],

        'other.uncategorized' => ['group' => 'other', 'label' => 'Niesklasyfikowane'],
    ],
];
