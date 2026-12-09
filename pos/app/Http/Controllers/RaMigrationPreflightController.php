<?php

namespace App\Http\Controllers;

use App\Services\RaMigrationPreflight;
use App\Support\RaStockSpreadsheet;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RaMigrationPreflightController extends RaOperationsController
{
    private const ROLES = ['owner'];

    public function index(Request $request)
    {
        return $this->page($request);
    }

    public function template(Request $request, string $kind, RaStockSpreadsheet $sheets)
    {
        $this->member($request, self::ROLES);
        abort_unless(isset(RaMigrationPreflight::RECORDS[$kind]), 404);
        $definition = RaMigrationPreflight::RECORDS[$kind];

        return $sheets->download('csv', 'migration-'.$kind, [[...$definition['required'], ...$definition['optional']]]);
    }

    public function preview(Request $request, RaStockSpreadsheet $sheets, RaMigrationPreflight $migration)
    {
        $branches = $this->branches($request, self::ROLES);
        $rules = ['source' => 'required|string|max:100', 'branch_map' => 'sometimes|array', 'branch_map.*' => 'nullable|string|max:120'];
        foreach (RaMigrationPreflight::RECORDS as $kind => $definition) {
            $rules[$kind] = 'nullable|file|max:2048';
        }
        $data = $request->validate($rules);
        $branchMap = [];
        foreach ($data['branch_map'] ?? [] as $branchId => $source) {
            $source = trim((string) $source);
            if ($source === '') {
                continue;
            }
            abort_unless($branches->contains(fn ($branch) => (string) $branch->id === (string) $branchId), 403);
            if (isset($branchMap[$source])) {
                throw ValidationException::withMessages(['branch_map' => 'Each source branch may map to one POS branch.']);
            }
            $branchMap[$source] = (int) $branchId;
        }
        $files = [];
        foreach (RaMigrationPreflight::RECORDS as $kind => $definition) {
            if ($request->hasFile($kind)) {
                try {
                    $files[$kind] = $sheets->read($request->file($kind));
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([$kind => $e->validator->errors()->first()]);
                }
            }
        }
        if (!$files) {
            throw ValidationException::withMessages(['files' => 'Upload at least one migration file.']);
        }
        return $this->page($request, [
            'source' => $data['source'],
            'report' => $migration->review($files, $branchMap),
            'currentMap' => $data['branch_map'] ?? [],
        ]);
    }

    private function page(Request $request, array $data = [])
    {
        return response()->view('ra.migration-preflight', $data + [
            'branches' => $this->branches($request, self::ROLES),
            'definitions' => RaMigrationPreflight::RECORDS,
        ])->header('Cache-Control', 'private, no-store');
    }
}
