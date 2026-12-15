<?php

declare(strict_types=1);

/**
 * Egyptian payroll constants (HR, Dec 2026).
 *
 * These are the numbers the payslip is computed with, in one place so
 * the owner can update them when the state changes them every January.
 * Sources are written next to each block; nothing here is a guess.
 */

return [
    // Social insurance (Law 148/2019). The employee share is withheld
    // from the salary, the employer share is a cost on top of it. The
    // insurable wage is capped: the National Authority for Social
    // Insurance raised the floor to 2,700 and the ceiling to 16,700
    // from 1 January 2026.
    'insurance' => [
        'employee_rate' => 0.11,
        'employer_rate' => 0.1875,
        'min_wage' => 2700.0,
        'max_wage' => 16700.0,
    ],

    // Payroll income tax (Law 91/2005 as amended by Law 7/2024): a
    // personal exemption of 20,000 a year, then bands. Each entry is
    // the top of the band and its rate; the last band is open-ended.
    'tax' => [
        'personal_exemption' => 20000.0,
        'brackets' => [
            ['up_to' => 40000.0, 'rate' => 0.0],
            ['up_to' => 55000.0, 'rate' => 0.10],
            ['up_to' => 70000.0, 'rate' => 0.15],
            ['up_to' => 200000.0, 'rate' => 0.20],
            ['up_to' => 400000.0, 'rate' => 0.225],
            ['up_to' => 1200000.0, 'rate' => 0.25],
            ['up_to' => null, 'rate' => 0.275],
        ],
    ],

    // Annual leave (Labor Law 14/2025, article 124, in force since
    // 1 September 2025). The over-50 and disability tiers need data
    // the employee record does not hold yet, so they are not applied.
    'leave' => [
        'first_year' => 15,
        'from_second_year' => 21,
        'after_ten_years' => 30,
        'over_fifty' => 30,
        'disability' => 45,
        // A month is treated as 30 days for one day's pay.
        'days_per_month' => 30,
    ],

    // End-of-service gratuity. Egyptian law does not give every
    // employee a gratuity on leaving: the half-month / one-month rate
    // applies to the cases the law names (for example work after 60
    // for someone with no old-age insurance). So the settlement offers
    // it as a switch the owner turns on, never automatically.
    'end_of_service' => [
        'months_per_year_first_five' => 0.5,
        'months_per_year_after' => 1.0,
        'first_years' => 5,
    ],
];
