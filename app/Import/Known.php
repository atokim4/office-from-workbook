<?php

namespace App\Import;

/** What the app already has, as far as matching needs it. Plain arrays, so the planner never touches the database. */
final class Known
{
    /**
     * @param  array<int, array<string, mixed>>  $customers  id => row
     * @param  array<int, array<string, mixed>>  $staff
     * @param  array<int, array<string, mixed>>  $jobs  each with customer and worker as 'db:ID'
     * @param  array<int, array<string, mixed>>  $quotes
     * @param  array<int, array<string, mixed>>  $invoices
     * @param  array<int, array<string, mixed>>  $hours
     */
    public function __construct(
        public array $customers = [],
        public array $staff = [],
        public array $jobs = [],
        public array $quotes = [],
        public array $invoices = [],
        public array $hours = [],
    ) {}
}
