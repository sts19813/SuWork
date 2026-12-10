<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseFile;
use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class AirbnbExpenseController extends Controller
{
    public function store(Request $request, string $externalExpenseId): JsonResponse
    {
        $validated = $request->validate([
            'property_uuid' => ['required', 'uuid', 'exists:properties,uuid'],
            'revision' => ['required', 'integer', 'min:0'],
            'concept' => ['required', 'string', 'max:190'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
            'currency' => ['required', 'in:MXN'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:4000'],
            'recorded_by_name' => ['required', 'string', 'max:190'],
            'recorded_by_role' => ['required', 'string', 'max:60'],
            'recorded_at' => ['required', 'date'],
            'file_keys' => ['nullable', 'array', 'max:5'],
            'file_keys.*' => ['required', 'uuid', 'distinct'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $files = array_values($request->file('files', []));
        $keys = array_values($validated['file_keys'] ?? []);
        abort_unless(count($files) === count($keys), 422, 'Cada archivo requiere su identificador de origen.');
        $fingerprintValues = $validated;
        unset($fingerprintValues['files']);
        $fingerprintValues['amount'] = number_format((float) $validated['amount'], 2, '.', '');
        $fingerprintValues['revision'] = (int) $validated['revision'];
        $fingerprintValues['description'] = $validated['description'] ?? '';
        $fingerprintValues['file_keys'] = $keys;
        $fingerprintValues['file_hashes'] = array_map(fn ($file): string => hash_file('sha256', $file->getRealPath()), $files);
        ksort($fingerprintValues);
        $fingerprint = hash('sha256', json_encode($fingerprintValues, JSON_THROW_ON_ERROR));
        $storedPaths = [];

        try {
            [$expense, $created] = DB::transaction(function () use ($externalExpenseId, $validated, $files, $keys, $fingerprint, &$storedPaths): array {
                $link = DB::table('airbnb_expense_links')->where('external_expense_id', $externalExpenseId)->lockForUpdate()->first();
                $property = Property::query()->where('uuid', $validated['property_uuid'])->lockForUpdate()->firstOrFail();
                abort_unless($property->airbnb_managed_at && filled($property->airbnb_external_property_id), 422, 'La propiedad no está enlazada con Reservas SuHomes.');

                if ($link && (int) $link->revision >= (int) $validated['revision']) {
                    abort_unless((int) $link->revision === (int) $validated['revision'] && hash_equals($link->fingerprint, $fingerprint), 409, 'La versión del gasto ya fue utilizada con otros datos.');

                    return [Expense::query()->findOrFail($link->expense_id), false];
                }

                $origin = $link ? json_decode($link->origin_snapshot, true, 512, JSON_THROW_ON_ERROR) : [
                    'name' => $validated['recorded_by_name'], 'role' => $validated['recorded_by_role'],
                    'recorded_at' => $validated['recorded_at'], 'external_expense_id' => $externalExpenseId,
                ];
                $description = trim((string) ($validated['description'] ?? ''));
                $description .= ($description === '' ? '' : "\n\n").'Registrado desde Reservas SuHomes por '.$origin['name'].' ('.$origin['role'].').';
                $attributes = ['property_id' => $property->id, 'concept' => $validated['concept'], 'amount' => (string) $validated['amount'], 'due_date' => $validated['expense_date'], 'description' => $description];
                $expense = $link ? Expense::query()->lockForUpdate()->findOrFail($link->expense_id) : new Expense;
                $expense->fill($attributes)->save();

                $previousManifest = $link ? json_decode($link->file_manifest, true, 512, JSON_THROW_ON_ERROR) : [];
                $manifest = [];
                foreach ($files as $index => $file) {
                    $key = $keys[$index];
                    $sha256 = hash_file('sha256', $file->getRealPath());
                    $previous = $previousManifest[$key] ?? null;
                    if ($previous && $previous['sha256'] === $sha256 && $expense->files()->whereKey($previous['id'])->exists()) {
                        $manifest[$key] = $previous;

                        continue;
                    }
                    $path = $file->store('expenses/'.$expense->id, 'public');
                    if (! $path) {
                        throw new RuntimeException('No se pudo guardar el comprobante.');
                    }
                    $storedPaths[] = $path;
                    $attachment = $expense->files()->create(['path' => $path, 'type' => $file->getMimeType() === 'application/pdf' ? ExpenseFile::TYPE_PDF : ExpenseFile::TYPE_IMAGE, 'mime_type' => $file->getMimeType(), 'original_name' => Str::limit(basename($file->getClientOriginalName()), 190, ''), 'size' => $file->getSize()]);
                    $manifest[$key] = ['id' => $attachment->id, 'sha256' => $sha256];
                }
                $retainedIds = array_column($manifest, 'id');
                $removedIds = array_values(array_diff(array_column($previousManifest, 'id'), $retainedIds));
                if ($removedIds !== []) {
                    $expense->files()->whereIn('id', $removedIds)->delete();
                }
                $values = ['expense_id' => $expense->id, 'revision' => (int) $validated['revision'], 'fingerprint' => $fingerprint, 'origin_snapshot' => json_encode($origin, JSON_THROW_ON_ERROR), 'file_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR), 'updated_at' => now()];
                if ($link) {
                    DB::table('airbnb_expense_links')->where('external_expense_id', $externalExpenseId)->update($values);
                } else {
                    DB::table('airbnb_expense_links')->insert($values + ['external_expense_id' => $externalExpenseId, 'created_at' => now()]);
                }

                return [$expense, ! $link];
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        return response()->json(['data' => $this->payload($externalExpenseId, $expense)], $created ? 201 : 200);
    }

    public function show(string $externalExpenseId): JsonResponse
    {
        $link = DB::table('airbnb_expense_links')->where('external_expense_id', $externalExpenseId)->first();
        abort_unless($link, 404);

        return response()->json(['data' => $this->payload($externalExpenseId, Expense::query()->findOrFail($link->expense_id))]);
    }

    /** @return array<string, mixed> */
    private function payload(string $externalExpenseId, Expense $expense): array
    {
        $link = DB::table('airbnb_expense_links')->where('external_expense_id', $externalExpenseId)->first();

        return ['external_expense_id' => $externalExpenseId, 'expense_uuid' => $expense->uuid, 'revision' => (int) $link->revision, 'amount' => $expense->amount, 'status' => $expense->status_label, 'origin' => json_decode($link->origin_snapshot, true, 512, JSON_THROW_ON_ERROR)];
    }
}
