<?php

// A public demo where every visitor works in a copy of their own. Off unless DEMO=1.
return [
    'on' => (bool) env('DEMO', false),
    'folder' => env('DEMO_FOLDER', storage_path('demo')),
    'most' => (int) env('DEMO_MOST', 200),               // copies at the same time
    'idle' => (int) env('DEMO_IDLE', 600),               // seconds without a request before a copy may be replaced
    'bytes' => (int) env('DEMO_BYTES', 5 * 1024 * 1024), // one copy, database and workbooks together
    'today' => '2026-12-28',                             // the day the demo workbook was written for; it stays that day in the demo
    'workbooks' => [
        'thornbeck' => ['sealed/s1.xlsx', 'Thornbeck Plumbing.xlsx', 'Another made-up firm, with its own headings and habits.'],
        'practice' => ['practice/books/4-money.xlsx', 'Amounts typed by hand.xlsx', 'Amounts as text, other currencies, formulas with old results.'],
        'larkmoor' => ['database/demo/larkmoor-office.xlsx', 'Larkmoor office.xlsx', 'The file this demo started with. A second time, nothing changes.'],
    ],
];
