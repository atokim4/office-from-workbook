<?php

namespace App\Http\Controllers;

use App\Demo\Demo;
use App\Import\ImportService;
use App\Import\Plan;
use App\Import\Unit;
use App\Office\Access;
use App\Office\Refused;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Owner only: an old workbook can hold anything, pay included. */
class ImportController
{
    public function __construct(private readonly ImportService $imports) {}

    public function index(Request $request)
    {
        Access::of($request->user())->owner();

        return DB::table('imports')->where('state', '<>', 'preview')->orderByDesc('id')->get(['id', 'file_name', 'state', 'counts', 'updated_at']);
    }

    /** A finished import as it was stored: what became of each row stays readable after records are edited. */
    public function show(Request $request, int $id)
    {
        Access::of($request->user())->owner();
        $import = DB::table('imports')->find($id);
        if (! $import || $import->state === 'preview') {
            throw new Refused('There is no such import.', 404);
        }
        $rows = DB::table('import_rows')->where('import_id', $id)->orderBy('id')->get()->map(fn ($r) => ['id' => $r->unit, 'sheet' => $r->sheet, 'row' => $r->row, 'kind' => $r->kind,
            'status' => $r->status, 'raw' => json_decode($r->raw), 'into' => null, 'because' => (string) $r->because, 'asks' => json_decode($r->asks), 'notes' => json_decode($r->notes),
            'record_id' => $import->state === 'done' ? $r->record_id : null]);

        return ['id' => $id, 'file_name' => $import->file_name, 'state' => $import->state, 'counts' => json_decode($import->counts), 'money' => json_decode($import->money),
            'listed' => DB::table('import_listed')->where('import_id', $id)->orderBy('id')->get(['kind', 'sheet', 'row', 'text']), 'rows' => $rows];
    }

    public function store(Request $request)
    {
        Access::of($request->user())->owner();
        Demo::closed('This demo takes no files of your own, so nobody\'s real data ends up in it. Choose one of the workbooks here.');
        $file = $request->validate(['workbook' => 'required|file|max:10240'])['workbook'];

        return $this->imports->upload($file->getRealPath(), $file->getClientOriginalName(), $request->user()->id);
    }

    public function preview(Request $request, int $id)
    {
        Access::of($request->user())->owner();
        $answers = $this->answers($request);

        return $this->page($this->imports->preview($id, $answers), $answers);
    }

    public function commit(Request $request, int $id)
    {
        Access::of($request->user())->owner();
        $answers = $this->answers($request);
        $digest = $request->validate(['digest' => 'required|string|size:64'])['digest'];

        return $this->page($this->imports->commit($id, $digest, $answers), $answers);
    }

    public function answer(Request $request, int $id)
    {
        Access::of($request->user())->owner();
        $answers = $this->answers($request);

        return $this->page($this->imports->answer($id, $answers), $answers);
    }

    public function undo(Request $request, int $id)
    {
        Access::of($request->user())->owner();
        $this->imports->undo($id);

        return response()->noContent();
    }

    /** @return array<string, string> */
    private function answers(Request $request): array
    {
        return array_map(strval(...), $request->validate(['answers' => 'sometimes|array|max:5000', 'answers.*' => 'nullable|string|max:500'])['answers'] ?? []);
    }

    private function page(Plan $plan, array $answers): array
    {
        return [
            'digest' => $plan->digest(),
            'counts' => $plan->counts(),
            'money' => $plan->money($answers),
            'listed' => $plan->listed,
            'rows' => array_map(fn (Unit $u) => ['id' => $u->id, 'sheet' => $u->table->sheet->name, 'row' => $u->row, 'kind' => $u->kind(), 'status' => $u->status(),
                'raw' => $u->raw, 'values' => $u->values, 'into' => $u->into, 'because' => $u->because, 'asks' => $u->asks, 'notes' => $u->notes], array_values($plan->units)),
        ];
    }
}
